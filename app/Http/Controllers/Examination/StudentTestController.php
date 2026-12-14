<?php
namespace App\Http\Controllers\Examination;
use App\Domain\Examination\AttemptService;
use App\Domain\Examination\EvaluationService;
use App\Domain\Examination\ResultService;
use App\Http\Controllers\Controller;
use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\ReevaluationRequest;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class StudentTestController extends Controller
{
    public function __construct(private AttemptService $attempts, private ResultService $results, private EvaluationService $evaluation, private AuditLogger $audit) {}

    private function visibleTests(Request $r){
        $orgs=$r->user()->activeOrganizations()->pluck('organizations.id');
        $groupIds=$r->user()->studentGroups()->pluck('student_groups.id');
        return ExamTest::where('status','published')->whereNotNull('published_version_id')
            ->where(fn($q)=>$q->where('visibility','platform')
                ->orWhere(fn($o)=>$o->where('visibility','organization')->whereIn('organization_id',$orgs)))
            // Phase 8: assigned tests are only visible to covered students.
            ->where(fn($q)=>$q->where('visibility','platform')->orWhereDoesntHave('assignments')
                ->orWhereHas('assignments',fn($a)=>$a->whereIn('organization_id',$orgs)
                    ->where(fn($x)=>$x->where(fn($w)=>$w->whereNull('user_id')->whereNull('student_group_id'))
                        ->orWhere('user_id',$r->user()->id)
                        ->orWhereIn('student_group_id',$groupIds))));
    }
    public function index(Request $r){
        $tests=$this->visibleTests($r)->with('examination:id,name_en')->withCount('testQuestions')->latest('published_at')->paginate(15);
        $tests->getCollection()->transform(function($t) use ($r){
            $used=ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$t->id)->count();
            $inProgress=ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$t->id)->where('status','in_progress')->first();
            $t->attempts_used=$used; $t->attempts_remaining=$t->max_attempts===null?null:max(0,$t->max_attempts-$used);
            $t->in_progress_attempt_id=$inProgress?->id; $t->available=$t->isAvailableNow();
            $t->bookmarked=\App\Models\Bookmark::where('user_id',$r->user()->id)->where('bookmarkable_type','exam_test')->where('bookmarkable_id',$t->id)->exists();
            return $t;
        });
        return Inertia::render('Student/Tests',['tests'=>$tests]);
    }
    public function show(Request $r, ExamTest $test){
        abort_unless($this->visibleTests($r)->whereKey($test->id)->exists(),403);
        $used=ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$test->id)->count();
        $inProgress=ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$test->id)->where('status','in_progress')->first();
        $myAttempts=ExamAttempt::where('user_id',$r->user()->id)->where('exam_test_id',$test->id)->latest()->get();
        return Inertia::render('Student/TestDetail',['test'=>$test->load('examination:id,name_en'),
            'questionCount'=>$test->testQuestions()->count(),'attemptsUsed'=>$used,
            'attemptsRemaining'=>$test->max_attempts===null?null:max(0,$test->max_attempts-$used),
            'hasAccess'=>app(\App\Domain\Finance\EntitlementService::class)->hasTestAccess($r->user(),$test),
            'inProgressAttemptId'=>$inProgress?->id,'available'=>$test->isAvailableNow(),'myAttempts'=>$myAttempts]);
    }
    public function start(Request $r, ExamTest $test){
        $attempt=$this->attempts->start($r->user(),$test,$r);
        return redirect()->route('student.attempts.show',$attempt);
    }

    private function ownAttempt(Request $r, ExamAttempt $attempt): ExamAttempt {
        if ($attempt->user_id!==$r->user()->id) {
            $this->attempts->logEvent($attempt,'unauthorized_access',$r,['by'=>$r->user()->id]);
            abort(403);
        }
        return $attempt;
    }
    public function attempt(Request $r, ExamAttempt $attempt){
        $this->ownAttempt($r,$attempt);
        if ($this->attempts->expireIfNeeded($attempt,$r) && $attempt->fresh()->isTerminal())
            return redirect()->route('student.attempts.result',$attempt);
        $this->attempts->checkSuspicious($attempt,$r);
        $attempt->load(['test:id,title_en,title_ne,language_mode,multiple_select_scoring','questions']);
        return Inertia::render('Student/Attempt',[
            'attempt'=>['id'=>$attempt->id,'uuid'=>$attempt->uuid,'status'=>$attempt->status,
                'started_at'=>$attempt->started_at->toIso8601String(),'expires_at'=>$attempt->expires_at->toIso8601String(),
                'server_now'=>now()->toIso8601String(),'total_marks'=>$attempt->total_marks],
            'test'=>$attempt->test,
            'questions'=>$attempt->questions->map(fn($aq)=>[
                'id'=>$aq->id,'sort_order'=>$aq->sort_order,'marks'=>$aq->marks,'negative_marks'=>$aq->negative_marks,
                'section_id'=>$aq->section_id,'snapshot'=>$aq->snapshot,'answer'=>$aq->answer,
                'is_marked_for_review'=>$aq->is_marked_for_review,'client_revision'=>$aq->client_revision,'time_spent_seconds'=>$aq->time_spent_seconds ?? 0]),
        ]);
    }
    public function sync(Request $r, ExamAttempt $attempt){
        $this->ownAttempt($r,$attempt);
        $terminal=$this->attempts->expireIfNeeded($attempt,$r);
        $attempt->refresh();
        return response()->json(['status'=>$attempt->status,'server_now'=>now()->toIso8601String(),
            'expires_at'=>$attempt->expires_at->toIso8601String(),
            'remaining_seconds'=>max(0,now()->diffInSeconds($attempt->expires_at,false)),'terminal'=>$terminal]);
    }
    public function save(Request $r, ExamAttempt $attempt, AttemptQuestion $attemptQuestion){
        $this->ownAttempt($r,$attempt);
        abort_unless($attemptQuestion->exam_attempt_id===$attempt->id,404);
        $data=$r->validate(['answer'=>'nullable|array','is_marked_for_review'=>'boolean','revision'=>'required|integer|min:0','time_spent_seconds'=>'nullable|integer|min:0']);
        try {
            $row=$this->attempts->saveAnswer($attempt,$attemptQuestion,$data['answer']??null,(bool)($data['is_marked_for_review']??false),(int)$data['revision'],$r,(int)($data['time_spent_seconds']??0));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode()===409 && str_starts_with($e->getMessage(),'{'))
                return response()->json(json_decode($e->getMessage(),true),409);
            throw $e;
        }
        return response()->json(['saved'=>true,'revision'=>$row->client_revision,'server_now'=>now()->toIso8601String(),
            'remaining_seconds'=>max(0,now()->diffInSeconds($attempt->expires_at,false))]);
    }
    public function submit(Request $r, ExamAttempt $attempt){
        $this->ownAttempt($r,$attempt);
        $data=$r->validate(['idempotency_key'=>'nullable|string|max:100']);
        $done=$this->attempts->submit($attempt,$data['idempotency_key']??$r->header('Idempotency-Key'),$r);
        if ($r->expectsJson()) return response()->json(['status'=>$done->status,'attempt_id'=>$done->id,
            'result_url'=>route('student.attempts.result',$done)]);
        return redirect()->route('student.attempts.result',$done);
    }
    public function result(Request $r, ExamAttempt $attempt){
        if ($attempt->user_id!==$r->user()->id && !$r->user()->can('view',$attempt)) {
            $this->attempts->logEvent($attempt,'unauthorized_access',$r,['by'=>$r->user()->id]); abort(403);
        }
        $this->attempts->expireIfNeeded($attempt,$r); $attempt->refresh();
        abort_unless($attempt->isTerminal(),409,'Attempt is still in progress.');
        $this->results->maybeRelease($attempt); $attempt->refresh();
        $released=(bool)$attempt->result_released_at;
        $keysReleased=$released && $this->results->answerKeyReleased($attempt);
        $attempt->load(['test','questions.subject','reevaluations']);
        return Inertia::render('Student/Result',[
            'attempt'=>$attempt,'test'=>$attempt->test,'released'=>$released,'keysReleased'=>$keysReleased,
            'rank'=>$released?$this->results->rankAndPercentile($attempt):null,
            'subjectAnalysis'=>$released?$this->evaluation->subjectAnalysis($attempt):[],
            'questions'=>$attempt->questions->map(fn($aq)=>[
                'id'=>$aq->id,'sort_order'=>$aq->sort_order,'marks'=>$aq->marks,'negative_marks'=>$aq->negative_marks,
                'snapshot'=>$aq->snapshot,'answer'=>$aq->answer,'is_correct'=>$released?$aq->is_correct:null,
                'marks_awarded'=>$released?$aq->marks_awarded:null,
                'answer_key'=>$keysReleased?($aq->key_override ?: $aq->answer_key):null]),
            'reevaluations'=>$attempt->reevaluations,
        ]);
    }
    public function requestReevaluation(Request $r, ExamAttempt $attempt){
        $this->ownAttempt($r,$attempt);
        abort_unless($attempt->isTerminal() && $attempt->result_released_at,422,'Result is not released yet.');
        $data=$r->validate(['reason'=>'required|string|min:10|max:2000']);
        abort_if(ReevaluationRequest::where('exam_attempt_id',$attempt->id)->whereIn('status',['requested','under_review'])->exists(),422,'An open re-evaluation request already exists.');
        $req=ReevaluationRequest::create(['exam_attempt_id'=>$attempt->id,'user_id'=>$r->user()->id,'reason'=>$data['reason'],
            'status'=>'requested','old_score'=>$attempt->score,'requested_at'=>now()]);
        $attempt->increment('reevaluation_count');
        $this->attempts->logEvent($attempt,'reevaluation_requested',$r);
        $this->audit->log('attempts.reevaluation_requested',$r->user(),$attempt);
        return back()->with('success','Re-evaluation requested.');
    }
    public function image(Request $r, ExamAttempt $attempt, AttemptQuestion $attemptQuestion, int $index){
        $this->ownAttempt($r,$attempt);
        abort_unless($attemptQuestion->exam_attempt_id===$attempt->id,404);
        $path=$attemptQuestion->snapshot['images'][$index]['path']??null;
        abort_unless($path && Storage::disk('private')->exists($path),404);
        return Storage::disk('private')->response($path);
    }
    public function optionImage(Request $r, ExamAttempt $attempt, AttemptQuestion $attemptQuestion, int $key){
        $this->ownAttempt($r,$attempt);
        abort_unless($attemptQuestion->exam_attempt_id===$attempt->id,404);
        $path=collect($attemptQuestion->snapshot['options']??[])->firstWhere('key',$key)['image_path']??null;
        abort_unless($path && Storage::disk('private')->exists($path),404);
        return Storage::disk('private')->response($path);
    }
}
