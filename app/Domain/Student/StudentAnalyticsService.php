<?php
namespace App\Domain\Student;

use App\Models\AttemptQuestion;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Every number here is computed from real records — no cached or
 * hardcoded statistics. Definitions:
 * - average score: mean percentage across submitted/auto-submitted attempts
 * - learning progress: completed published lessons / total published
 *   lessons across active+completed enrollments (0 when no lessons)
 * - streak: consecutive Asia/Kathmandu calendar days with a learning
 *   activity or a submitted attempt, ending today or yesterday
 */
class StudentAnalyticsService
{
    public function submittedAttempts(User $user)
    {
        return ExamAttempt::where('user_id',$user->id)
            ->whereIn('status',['submitted','auto_submitted']);
    }

    public function summary(User $user): array
    {
        $submitted = $this->submittedAttempts($user);
        $attempted = (clone $submitted)->count();
        $avg = $attempted ? round((float)(clone $submitted)->avg('percentage'),1) : null;

        $enrollments = Enrollment::where('user_id',$user->id)
            ->whereIn('status',['active','completed'])->with('course.publishedLessons')->get();
        $totalLessons = $enrollments->sum(fn($e)=>$e->course?->publishedLessons->count() ?? 0);
        $lessonIds = $enrollments->flatMap(fn($e)=>$e->course?->publishedLessons->pluck('id') ?? collect());
        $completedLessons = $lessonIds->isEmpty() ? 0 :
            LessonProgress::where('user_id',$user->id)->whereIn('course_lesson_id',$lessonIds)
                ->where('status','completed')->count();
        $progress = $totalLessons > 0 ? round($completedLessons/$totalLessons*100,1) : 0.0;

        return [
            'enrolled_courses' => $enrollments->count(),
            'tests_attempted' => $attempted,
            'average_score' => $avg,
            'learning_progress' => $progress,
            'completed_lessons' => $completedLessons,
            'total_lessons' => $totalLessons,
            'study_streak' => $this->streak($user),
        ];
    }

    /** @return list<string> Y-m-d dates (Asia/Kathmandu) with activity */
    public function activeDates(User $user): array
    {
        $tz = 'Asia/Kathmandu';
        $dates = LearningActivity::where('user_id',$user->id)->pluck('occurred_at')
            ->map(fn($d)=>CarbonImmutable::parse($d)->setTimezone($tz)->format('Y-m-d'));
        $attemptDates = $this->submittedAttempts($user)->whereNotNull('submitted_at')->pluck('submitted_at')
            ->map(fn($d)=>CarbonImmutable::parse($d)->setTimezone($tz)->format('Y-m-d'));
        return $dates->merge($attemptDates)->unique()->sort()->values()->all();
    }

    public function streak(User $user): int
    {
        $set = array_flip($this->activeDates($user));
        $today = CarbonImmutable::now('Asia/Kathmandu')->startOfDay();
        // Streak survives until end of today: start from today, else yesterday.
        $cursor = isset($set[$today->format('Y-m-d')]) ? $today : $today->subDay();
        $streak = 0;
        while (isset($set[$cursor->format('Y-m-d')])) {
            $streak++;
            $cursor = $cursor->subDay();
        }
        return $streak;
    }

    /** Last 30 days activity flags for the history calendar. */
    public function last30Days(User $user): array
    {
        $set = array_flip($this->activeDates($user));
        $today = CarbonImmutable::now('Asia/Kathmandu')->startOfDay();
        $days = [];
        for ($i=29;$i>=0;$i--) {
            $d = $today->subDays($i);
            $days[] = ['date'=>$d->format('Y-m-d'),'label'=>$d->format('d M'),'active'=>isset($set[$d->format('Y-m-d')])];
        }
        return $days;
    }

    /** Score trend: submitted attempts oldest -> newest. */
    public function scoreTrend(User $user, int $limit=20): array
    {
        return $this->submittedAttempts($user)->with('test:id,title_en')
            ->orderBy('submitted_at')->limit($limit)->get()
            ->map(fn($a)=>[
                'attempt_id'=>$a->id,'test'=>$a->test?->title_en,
                'percentage'=>$a->percentage!==null?(float)$a->percentage:null,
                'score'=>$a->score!==null?(float)$a->score:null,
                'submitted_at'=>$a->submitted_at?->toIso8601String(),
            ])->all();
    }

    private function attemptQuestions(User $user): Collection
    {
        return AttemptQuestion::whereHas('attempt',fn($q)=>$q->where('user_id',$user->id)
            ->whereIn('status',['submitted','auto_submitted']))->get();
    }

    /** Accuracy grouped by a key resolver; attempted = answer not null. */
    private function accuracyBy(User $user, callable $keyOf, callable $labelOf): array
    {
        $groups = [];
        foreach ($this->attemptQuestions($user) as $aq) {
            $key = $keyOf($aq);
            if ($key === null) continue;
            $groups[$key] ??= ['key'=>$key,'label'=>$labelOf($key),'attempted'=>0,'correct'=>0,'incorrect'=>0,'unattempted'=>0,'marks'=>0.0,'obtained'=>0.0];
            $groups[$key]['marks'] += (float)$aq->marks;
            $groups[$key]['obtained'] += (float)($aq->marks_awarded ?? 0);
            if ($aq->answer === null || $aq->answer === []) { $groups[$key]['unattempted']++; continue; }
            $groups[$key]['attempted']++;
            if ($aq->is_correct) $groups[$key]['correct']++; else $groups[$key]['incorrect']++;
        }
        foreach ($groups as &$g) {
            $g['accuracy'] = $g['attempted']>0 ? round($g['correct']/$g['attempted']*100,1) : null;
            $g['marks']=round($g['marks'],2); $g['obtained']=round($g['obtained'],2);
        }
        return array_values($groups);
    }

    public function subjectPerformance(User $user): array
    {
        $names = Subject::pluck('name_en','id');
        $rows = $this->accuracyBy($user, fn($aq)=>$aq->subject_id, fn($id)=>$names[$id] ?? 'Subject');
        usort($rows, fn($a,$b)=>($b['accuracy']??-1)<=>($a['accuracy']??-1));
        return $rows;
    }

    public function difficultyPerformance(User $user): array
    {
        $order = ['easy'=>0,'medium'=>1,'hard'=>2,'expert'=>3];
        $rows = $this->accuracyBy($user,
            fn($aq)=>$aq->snapshot['difficulty'] ?? null,
            fn($k)=>ucfirst((string)$k));
        usort($rows, fn($a,$b)=>($order[$a['key']]??9)<=>($order[$b['key']]??9));
        return $rows;
    }

    /**
     * Weak topics: topic accuracy with at least $minAttempted attempted
     * questions, weakest first. Topic comes from attempt_questions.topic_id
     * (populated at attempt start) or the preserved snapshot mapping.
     */
    public function weakTopics(User $user, int $minAttempted=3, int $limit=10): array
    {
        $names = Topic::with('subject:id,name_en')->get()->keyBy('id');
        $rows = $this->accuracyBy($user,
            fn($aq)=>$aq->topic_id ?? ($aq->snapshot['mapping']['topic_id'] ?? null),
            function($id) use ($names) {
                $t = $names[$id] ?? null;
                return $t ? $t->name_en : 'Topic';
            });
        $rows = array_filter($rows, fn($r)=>$r['attempted'] >= $minAttempted);
        foreach ($rows as &$r) {
            $t = $names[$r['key']] ?? null;
            $r['topic_id'] = (int)$r['key'];
            $r['subject_id'] = $t?->subject_id;
            $r['subject'] = $t?->subject?->name_en;
        }
        usort($rows, fn($a,$b)=>($a['accuracy']??101)<=>($b['accuracy']??101));
        return array_slice(array_values($rows),0,$limit);
    }

    public function overallAccuracy(User $user): ?float
    {
        $qs = $this->attemptQuestions($user)->filter(fn($aq)=>$aq->answer!==null && $aq->answer!==[]);
        if ($qs->isEmpty()) return null;
        return round($qs->where('is_correct',true)->count()/$qs->count()*100,1);
    }
}
