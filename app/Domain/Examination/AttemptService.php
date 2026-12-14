<?php
namespace App\Domain\Examination;
use App\Models\AttemptEvent;
use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Server-authoritative attempt engine: timer, state machine, scoring
 * trigger. Client countdown is display-only. Save grace: 15 seconds
 * after expires_at for an in-flight save, then auto-submit.
 */
class AttemptService
{
    public const SAVE_GRACE_SECONDS = 15;
    public function __construct(private EvaluationService $evaluation, private ResultService $results) {}

    public function logEvent(ExamAttempt $attempt, string $event, ?Request $request=null, array $meta=[]): void
    {
        AttemptEvent::create(['exam_attempt_id'=>$attempt->id,'user_id'=>$attempt->user_id,'event'=>$event,
            'ip_address'=>$request?->ip(),'user_agent'=>$request?substr((string)$request->userAgent(),0,512):null,
            'meta'=>$meta?:null,'created_at'=>now()]);
    }

    public function start(User $user, ExamTest $test, Request $request): ExamAttempt
    {
        if ($test->status!=='published' || !$test->published_version_id)
            throw new HttpException(403,'This test is not published.');
        if ($test->visibility==='organization' && (!$test->organization_id || !$user->belongsToOrganization($test->organization_id)))
            throw new HttpException(403,'This test belongs to another organization.');
        // Phase 8: if this test has institution assignments, the student
        // must be covered by one (org-wide, group, or direct).
        $assignments=\App\Models\TestAssignment::where('exam_test_id',$test->id)->get();
        if ($test->visibility==='organization' && $assignments->isNotEmpty() && $test->created_by!==$user->id) {
            $groupIds=$user->studentGroups()->pluck('student_groups.id');
            $covered=$assignments->contains(function($a) use ($user,$groupIds){
                if (!$user->belongsToOrganization($a->organization_id)) return false;
                if ($a->user_id) return $a->user_id===$user->id;
                if ($a->student_group_id) return $groupIds->contains($a->student_group_id);
                return true; // org-wide assignment for a member
            });
            if (!$covered)
                throw new HttpException(403,'This test is assigned to specific students or groups.');
        }
        if ($test->visibility==='private' && $test->created_by!==$user->id)
            throw new HttpException(403,'This test is private.');
        $now=now();
        if ($test->starts_at && $test->starts_at->gt($now)) throw new HttpException(403,'This test has not started yet.');
        if ($test->ends_at && $test->ends_at->lt($now)) throw new HttpException(403,'This test has ended.');
        if ($test->access_type==='paid'
            && !app(\App\Domain\Finance\EntitlementService::class)->hasTestAccess($user,$test))
            throw new HttpException(403,'This is a paid test ('.$test->currency.' '.$test->price.'). Purchase it or subscribe to attempt.');

        return DB::transaction(function() use ($user,$test,$request){
            $existing=ExamAttempt::where('user_id',$user->id)->where('exam_test_id',$test->id)
                ->where('status','in_progress')->lockForUpdate()->first();
            if ($existing) {
                if ($existing->expires_at->isPast()) { $this->finalize($existing,'auto_submitted',$request); }
                else {
                    $this->logEvent($existing,'duplicate_start_blocked',$request);
                    $this->logEvent($existing,'resumed',$request);
                    $this->checkSuspicious($existing,$request);
                    return $existing->fresh();
                }
            }
            $used=ExamAttempt::where('user_id',$user->id)->where('exam_test_id',$test->id)->count();
            if ($test->max_attempts !== null && $used >= (int)$test->max_attempts)
                throw new HttpException(403,'Maximum attempts reached for this test.');
            $version=$test->publishedVersion;
            $snapshot=$version->snapshot;
            $attempt=ExamAttempt::create([
                'exam_test_id'=>$test->id,'test_version_id'=>$version->id,'user_id'=>$user->id,
                'attempt_number'=>$used+1,'status'=>'in_progress','started_at'=>now(),
                'expires_at'=>now()->addMinutes((int)($snapshot['duration_minutes']??$test->duration_minutes)),
                'last_activity_at'=>now(),'ip_address'=>$request->ip(),
                'user_agent'=>substr((string)$request->userAgent(),0,512),
                'total_marks'=>$snapshot['total_marks']??$test->total_marks,
            ]);
            $items=collect($snapshot['items']??[]);
            if (!empty($snapshot['shuffle_questions'])) $items=$items->shuffle();
            foreach ($items->values() as $i=>$item) {
                AttemptQuestion::create([
                    'exam_attempt_id'=>$attempt->id,'question_id'=>$item['question_id'],
                    'question_version_id'=>$item['question_version_id'],'section_id'=>$item['section_id']??null,
                    'subject_id'=>$item['subject_id']??null,'topic_id'=>$item['snapshot']['mapping']['topic_id']??null,'sort_order'=>$i,
                    'snapshot'=>TestBuilderService::studentSafeSnapshot($item['snapshot'], (bool)($snapshot['shuffle_options']??false), $attempt->id*1000+$i),
                    'answer_key'=>TestBuilderService::answerKeyFromSnapshot($item['snapshot']),
                    'marks'=>$item['marks'],'negative_marks'=>$item['negative_marks']??0,
                ]);
            }
            $this->logEvent($attempt,'started',$request);
            return $attempt->fresh();
        });
    }

    public function checkSuspicious(ExamAttempt $attempt, Request $request): void
    {
        if ($attempt->ip_address && $request->ip() && $attempt->ip_address!==$request->ip())
            $this->logEvent($attempt,'ip_changed',$request,['from'=>$attempt->ip_address,'to'=>$request->ip()]);
        $ua=substr((string)$request->userAgent(),0,512);
        if ($attempt->user_agent && $ua && $attempt->user_agent!==$ua)
            $this->logEvent($attempt,'user_agent_changed',$request);
    }

    /** Auto-submit if expired; returns true when attempt is terminal. */
    public function expireIfNeeded(ExamAttempt $attempt, ?Request $request=null): bool
    {
        if ($attempt->status==='in_progress' && $attempt->expires_at->isPast()) {
            $this->logEvent($attempt,'expired',$request);
            $this->finalize($attempt,'auto_submitted',$request);
            return true;
        }
        return $attempt->isTerminal();
    }

    public function saveAnswer(ExamAttempt $attempt, AttemptQuestion $aq, ?array $answer, bool $marked, int $revision, Request $request, int $timeSpentSeconds = 0): AttemptQuestion
    {
        // Expiry finalization must commit, so it happens before the save
        // transaction (throwing inside would roll the auto-submit back).
        $fresh=$attempt->fresh();
        if ($fresh->status==='in_progress' && now()->gt($fresh->expires_at->copy()->addSeconds(self::SAVE_GRACE_SECONDS))) {
            $this->logEvent($fresh,'expired',$request);
            $this->finalize($fresh,'auto_submitted',$request);
            throw new HttpException(410,'Time expired. Attempt auto-submitted.');
        }
        return DB::transaction(function() use ($attempt,$aq,$answer,$marked,$revision,$request,$timeSpentSeconds){
            $locked=ExamAttempt::lockForUpdate()->findOrFail($attempt->id);
            if ($locked->isTerminal()) throw new HttpException(409,'Attempt already submitted.');
            $row=AttemptQuestion::lockForUpdate()->findOrFail($aq->id);
            if ($revision < (int)$row->client_revision) {
                throw new HttpException(409, json_encode(['message'=>'Stale revision','server_revision'=>$row->client_revision,'server_answer'=>$row->answer,'is_marked_for_review'=>$row->is_marked_for_review]));
            }
            // Time-per-question: client-reported active seconds, sanity
            // clamped to the attempt duration and never decreasing.
            $durationCap = max(0, (int) $locked->started_at->diffInSeconds($locked->expires_at));
            $timeSpent = max((int) $row->time_spent_seconds, min($timeSpentSeconds, $durationCap));
            $row->forceFill(['answer'=>$answer,'is_marked_for_review'=>$marked,
                'time_spent_seconds'=>$timeSpent,
                'answered_at'=>$answer?now():null,'client_revision'=>$revision+1])->save();
            $locked->forceFill(['last_activity_at'=>now()])->save();
            $this->checkSuspicious($locked,$request);
            return $row->fresh();
        });
    }

    /** Idempotent: repeat submits return the already-evaluated attempt. */
    public function submit(ExamAttempt $attempt, ?string $idempotencyKey, Request $request): ExamAttempt
    {
        return DB::transaction(function() use ($attempt,$idempotencyKey,$request){
            $locked=ExamAttempt::lockForUpdate()->findOrFail($attempt->id);
            if ($locked->isTerminal()) return $locked;
            if ($idempotencyKey && !$locked->idempotency_key)
                $locked->forceFill(['idempotency_key'=>$idempotencyKey])->save();
            $status=$locked->expires_at->isPast() ? 'auto_submitted' : 'submitted';
            if ($status==='auto_submitted') $this->logEvent($locked,'expired',$request);
            return $this->finalize($locked,$status,$request);
        });
    }

    public function finalize(ExamAttempt $attempt, string $status, ?Request $request=null): ExamAttempt
    {
        if ($attempt->isTerminal()) return $attempt;
        $attempt->forceFill(['status'=>$status,'submitted_at'=>now(),'last_activity_at'=>now()])->save();
        $attempt=$this->evaluation->evaluate($attempt->fresh());
        $this->results->maybeRelease($attempt);
        $attempt->refresh();
        \App\Models\LearningActivity::record($attempt->user,'test_submitted',$attempt->test,
            ['attempt_id'=>$attempt->id,'score'=>(string)$attempt->score]);
        if ($attempt->result_released_at) {
            app(\App\Domain\Communication\NotificationDispatcher::class)->send($attempt->user,'results',null,
                \App\Mail\BrandedMail::resultReleased($attempt->user->name,$attempt->test?->title_en ?? 'Test',url('/student/results')));
            $attempt->user->notify(new \App\Notifications\ResultReleasedNotification(
                $attempt->test?->title_en ?? 'Test', $attempt->id));
        }
        $this->logEvent($attempt,$status,$request,['score'=>(string)$attempt->score]);
        return $attempt->fresh();
    }
}
