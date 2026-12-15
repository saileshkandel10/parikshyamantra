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

    // ------------------------------------------------------------ Phase 11
    /** Attempt questions in an optional date window (submitted attempts). */
    private function rangedQuestions(User $user, ?int $days, int $offsetDays = 0): Collection
    {
        $q = AttemptQuestion::whereHas('attempt', function ($a) use ($user, $days, $offsetDays) {
            $a->where('user_id', $user->id)->whereIn('status', ['submitted', 'auto_submitted']);
            if ($days) {
                $end = now()->subDays($offsetDays);
                $a->where('submitted_at', '>=', $end->copy()->subDays($days))->where('submitted_at', '<=', $end);
            }
        });
        return $q->with('attempt:id,submitted_at')->get();
    }

    private function accuracyRows(Collection $qs, callable $keyOf, callable $labelOf): array
    {
        $groups = [];
        foreach ($qs as $aq) {
            $key = $keyOf($aq);
            if ($key === null) continue;
            $groups[$key] ??= ['key' => $key, 'label' => $labelOf($key), 'attempted' => 0, 'correct' => 0,
                'incorrect' => 0, 'unattempted' => 0, 'marks' => 0.0, 'obtained' => 0.0,
                'time_seconds' => 0, 'timed' => 0, 'negative_loss' => 0.0];
            $groups[$key]['marks'] += (float) $aq->marks;
            $groups[$key]['obtained'] += (float) ($aq->marks_awarded ?? 0);
            if ((float) ($aq->marks_awarded ?? 0) < 0) $groups[$key]['negative_loss'] += abs((float) $aq->marks_awarded);
            if (($aq->time_spent_seconds ?? 0) > 0) {
                $groups[$key]['time_seconds'] += (int) $aq->time_spent_seconds;
                $groups[$key]['timed']++;
            }
            if ($aq->answer === null || $aq->answer === []) { $groups[$key]['unattempted']++; continue; }
            $groups[$key]['attempted']++;
            if ($aq->is_correct) $groups[$key]['correct']++; else $groups[$key]['incorrect']++;
        }
        foreach ($groups as &$g) {
            $g['accuracy'] = $g['attempted'] > 0 ? round($g['correct'] / $g['attempted'] * 100, 1) : null;
            $g['marks'] = round($g['marks'], 2); $g['obtained'] = round($g['obtained'], 2);
            $g['negative_loss'] = round($g['negative_loss'], 2);
            $g['avg_time_seconds'] = $g['timed'] > 0 ? round($g['time_seconds'] / $g['timed'], 1) : null;
        }
        return array_values($groups);
    }

    /** Full Phase-11 student analytics for a 7/30/90/all-day window. */
    public function detailed(User $user, ?int $days = null): array
    {
        $qs = $this->rangedQuestions($user, $days);
        $prevQs = $days ? $this->rangedQuestions($user, $days, $days) : collect();
        $subjectNames = Subject::pluck('name_en', 'id');
        $topics = Topic::with('subject:id,name_en')->get()->keyBy('id');
        $topicOf = fn ($aq) => $aq->topic_id ?? ($aq->snapshot['mapping']['topic_id'] ?? null);

        $subjects = $this->accuracyRows($qs, fn ($aq) => $aq->subject_id, fn ($id) => $subjectNames[$id] ?? 'Subject');
        $prevSubjects = collect($this->accuracyRows($prevQs, fn ($aq) => $aq->subject_id, fn ($id) => $subjectNames[$id] ?? 'Subject'))->keyBy('key');
        foreach ($subjects as &$s) {
            $prev = $prevSubjects[$s['key']]['accuracy'] ?? null;
            $s['trend'] = ($prev === null || $s['accuracy'] === null) ? null : round($s['accuracy'] - $prev, 1);
        }
        usort($subjects, fn ($a, $b) => ($b['accuracy'] ?? -1) <=> ($a['accuracy'] ?? -1));

        $topicRows = $this->accuracyRows($qs, $topicOf, fn ($id) => $topics[$id]?->name_en ?? 'Topic');
        $prevTopics = collect($this->accuracyRows($prevQs, $topicOf, fn ($id) => $topics[$id]?->name_en ?? 'Topic'))->keyBy('key');
        foreach ($topicRows as &$t) {
            $t['topic_id'] = (int) $t['key'];
            $t['subject_id'] = $topics[$t['key']]?->subject_id;
            $t['subject'] = $topics[$t['key']]?->subject?->name_en;
            $prev = $prevTopics[$t['key']]['accuracy'] ?? null;
            $t['trend'] = ($prev === null || $t['accuracy'] === null) ? null : round($t['accuracy'] - $prev, 1);
            $t['severity'] = $t['accuracy'] === null ? null
                : ($t['accuracy'] < 40 ? 'critical' : ($t['accuracy'] < 60 ? 'weak' : ($t['accuracy'] < 75 ? 'improving' : 'strong')));
        }
        $weak = array_values(array_filter($topicRows, fn ($t) => $t['attempted'] >= 3 && ($t['accuracy'] ?? 101) < 75));
        usort($weak, fn ($a, $b) => ($a['accuracy'] ?? 101) <=> ($b['accuracy'] ?? 101));
        usort($topicRows, fn ($a, $b) => ($a['accuracy'] ?? 101) <=> ($b['accuracy'] ?? 101));

        $difficulty = $this->accuracyRows($qs, fn ($aq) => $aq->snapshot['difficulty'] ?? null, fn ($k) => ucfirst((string) $k));
        $order = ['easy' => 0, 'medium' => 1, 'hard' => 2, 'expert' => 3];
        usort($difficulty, fn ($a, $b) => ($order[$a['key']] ?? 9) <=> ($order[$b['key']] ?? 9));

        // Time analysis
        $timed = $qs->filter(fn ($aq) => ($aq->time_spent_seconds ?? 0) > 0);
        $correctTimed = $timed->where('is_correct', true);
        $incorrectTimed = $timed->filter(fn ($aq) => $aq->answer && !$aq->is_correct);
        $time = [
            'avg_seconds' => $timed->isNotEmpty() ? round($timed->avg('time_spent_seconds'), 1) : null,
            'avg_correct_seconds' => $correctTimed->isNotEmpty() ? round($correctTimed->avg('time_spent_seconds'), 1) : null,
            'avg_incorrect_seconds' => $incorrectTimed->isNotEmpty() ? round($incorrectTimed->avg('time_spent_seconds'), 1) : null,
            'fastest_seconds' => $timed->isNotEmpty() ? (int) $timed->min('time_spent_seconds') : null,
            'slowest_seconds' => $timed->isNotEmpty() ? (int) $timed->max('time_spent_seconds') : null,
            'timed_questions' => $timed->count(),
            'insight' => null,
        ];
        if ($time['avg_correct_seconds'] !== null && $time['avg_incorrect_seconds'] !== null) {
            $time['insight'] = $time['avg_incorrect_seconds'] > $time['avg_correct_seconds'] * 1.5
                ? 'You spend much longer on questions you get wrong — consider skipping and returning later.'
                : ($time['avg_incorrect_seconds'] < $time['avg_correct_seconds'] * 0.6
                    ? 'Incorrect answers come quickly — slow down and re-read before answering.'
                    : 'Your pacing on correct and incorrect answers is balanced.');
        }

        // Trends: score % over time + rolling average + first vs recent
        $attempts = $this->submittedAttempts($user)
            ->when($days, fn ($q) => $q->where('submitted_at', '>=', now()->subDays($days)))
            ->with('test:id,title_en')->orderBy('submitted_at')->get();
        $trend = [];
        $window = [];
        foreach ($attempts as $a) {
            $window[] = (float) $a->percentage;
            if (count($window) > 5) array_shift($window);
            $trend[] = ['attempt_id' => $a->id, 'test' => $a->test?->title_en,
                'percentage' => (float) $a->percentage,
                'score' => $a->score !== null ? (float) $a->score : null,
                'rolling_avg' => round(array_sum($window) / count($window), 1),
                'submitted_at' => $a->submitted_at?->toIso8601String()];
        }
        $first = $attempts->take(3)->avg('percentage');
        $recent = $attempts->slice(-3)->avg('percentage');

        // Consistency: 12-week heatmap + active days/week + score
        $active = array_flip($this->activeDates($user));
        $today = CarbonImmutable::now('Asia/Kathmandu')->startOfDay();
        $heatmap = [];
        for ($i = 83; $i >= 0; $i--) {
            $d = $today->subDays($i);
            $heatmap[] = ['date' => $d->format('Y-m-d'), 'active' => isset($active[$d->format('Y-m-d')])];
        }
        $activeLast28 = collect($heatmap)->slice(-28)->where('active', true)->count();
        $consistency = [
            'heatmap' => $heatmap,
            'active_days_last_28' => $activeLast28,
            'active_days_per_week' => round($activeLast28 / 4, 1),
            'consistency_score' => round($activeLast28 / 28 * 100, 1),
            'streak' => $this->streak($user),
        ];

        $negativeLoss = round($qs->sum(fn ($aq) => (float) ($aq->marks_awarded ?? 0) < 0 ? abs((float) $aq->marks_awarded) : 0), 2);
        $history = LearningActivity::where('user_id', $user->id)
            ->when($days, fn ($q) => $q->where('occurred_at', '>=', now()->subDays($days)))
            ->latest('occurred_at')->limit(30)->get()
            ->map(fn ($h) => ['type' => $h->activity_type, 'meta' => $h->meta,
                'occurred_at' => $h->occurred_at?->toIso8601String()])->all();

        return [
            'range_days' => $days,
            'subjects' => $subjects,
            'topics' => $topicRows,
            'weak_topics' => array_slice($weak, 0, 10),
            'difficulty' => $difficulty,
            'time' => $time,
            'trend' => $trend,
            'improvement' => [
                'first_avg' => $first !== null ? round((float) $first, 1) : null,
                'recent_avg' => $recent !== null ? round((float) $recent, 1) : null,
                'change' => ($first !== null && $recent !== null && $attempts->count() > 3)
                    ? round((float) $recent - (float) $first, 1) : null,
            ],
            'consistency' => $consistency,
            'negative_mark_loss' => $negativeLoss,
            'history' => $history,
            'totals' => [
                'attempts' => $attempts->count(),
                'questions_attempted' => $qs->filter(fn ($aq) => $aq->answer)->count(),
                'accuracy' => ($att = $qs->filter(fn ($aq) => $aq->answer))->isNotEmpty()
                    ? round($att->where('is_correct', true)->count() / $att->count() * 100, 1) : null,
            ],
        ];
    }

    /** Topics due for spaced revision: last seen + accuracy based interval. */
    public function revisionDue(User $user): array
    {
        $qs = $this->rangedQuestions($user, null);
        $topics = Topic::with('subject:id,name_en')->get()->keyBy('id');
        $byTopic = [];
        foreach ($qs as $aq) {
            $tid = $aq->topic_id ?? ($aq->snapshot['mapping']['topic_id'] ?? null);
            if (!$tid || !$aq->answer) continue;
            $byTopic[$tid] ??= ['attempted' => 0, 'correct' => 0, 'last' => null];
            $byTopic[$tid]['attempted']++;
            if ($aq->is_correct) $byTopic[$tid]['correct']++;
            $when = $aq->attempt?->submitted_at;
            if ($when && (!$byTopic[$tid]['last'] || $when->gt($byTopic[$tid]['last']))) $byTopic[$tid]['last'] = $when;
        }
        $due = [];
        foreach ($byTopic as $tid => $row) {
            $accuracy = $row['attempted'] ? $row['correct'] / $row['attempted'] * 100 : 0;
            $interval = $accuracy < 50 ? 2 : ($accuracy < 75 ? 5 : 12); // days
            $dueAt = $row['last']?->copy()->addDays($interval);
            if ($dueAt && $dueAt->isPast()) {
                $due[] = ['topic_id' => (int) $tid, 'topic' => $topics[$tid]?->name_en ?? 'Topic',
                    'subject' => $topics[$tid]?->subject?->name_en,
                    'accuracy' => round($accuracy, 1), 'attempted' => $row['attempted'],
                    'last_attempted_at' => $row['last']->toIso8601String(),
                    'days_overdue' => (int) $dueAt->diffInDays(now())];
            }
        }
        usort($due, fn ($a, $b) => $b['days_overdue'] <=> $a['days_overdue']);
        return $due;
    }
}
