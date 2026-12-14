<?php
namespace App\Domain\AI;

use App\Domain\Student\StudentAnalyticsService;
use App\Models\Examination;
use App\Models\StudyMaterial;
use App\Models\StudyPlan;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Personalized study planner. Rule-based generation always works;
 * topics are weighted by weak-topic accuracy and syllabus subjects.
 */
class StudyPlannerService
{
    public function __construct(private StudentAnalyticsService $analytics, private AiService $ai) {}

    public function generate(User $user, ?int $examinationId, string $targetDate, int $dailyMinutes): StudyPlan
    {
        $this->ai->logBasic($user, 'planner', "plan:{$examinationId}:{$targetDate}:{$dailyMinutes}");
        $start = CarbonImmutable::now('Asia/Kathmandu')->startOfDay();
        $target = CarbonImmutable::parse($targetDate)->startOfDay();
        if ($target->lte($start)) $target = $start->addDays(30);
        $days = max(1, (int) $start->diffInDays($target));

        $examination = $examinationId ? Examination::find($examinationId) : null;
        $subjects = collect();
        if ($examination) {
            $version = SyllabusVersion::where('examination_id', $examination->id)
                ->where('is_current', true)->where('status', 'published')->first()
                ?? SyllabusVersion::where('examination_id', $examination->id)->where('status', 'published')->latest()->first();
            if ($version) $subjects = $version->subjects()->get();
        }
        $weak = collect($this->analytics->weakTopics($user, 3, 20));
        $weakSubjectIds = $weak->pluck('subject_id')->filter()->unique();
        if ($subjects->isEmpty()) {
            $subjects = Subject::whereIn('id', $weakSubjectIds ?: [0])->get();
        }
        if ($subjects->isEmpty()) {
            $subjects = Subject::orderBy('name_en')->limit(5)->get();
        }

        // Build a weighted topic pool: weak topics first, then syllabus topics.
        $pool = [];
        foreach ($weak as $t) {
            $pool[] = ['subject_id' => $t['subject_id'], 'topic_id' => $t['topic_id'],
                'label' => $t['label'], 'subject' => $t['subject'], 'weak' => true, 'accuracy' => $t['accuracy']];
        }
        foreach ($subjects as $subject) {
            foreach (Topic::where('subject_id', $subject->id)->orderBy('name_en')->limit(20)->get() as $topic) {
                if (collect($pool)->contains('topic_id', $topic->id)) continue;
                $pool[] = ['subject_id' => $subject->id, 'topic_id' => $topic->id,
                    'label' => $topic->name_en, 'subject' => $subject->name_en, 'weak' => false, 'accuracy' => null];
            }
            if (!collect($pool)->contains('subject_id', $subject->id)) {
                $pool[] = ['subject_id' => $subject->id, 'topic_id' => null,
                    'label' => $subject->name_en, 'subject' => $subject->name_en, 'weak' => false, 'accuracy' => null];
            }
        }
        if (!$pool) {
            $pool[] = ['subject_id' => null, 'topic_id' => null, 'label' => 'General revision', 'subject' => null, 'weak' => false, 'accuracy' => null];
        }

        return DB::transaction(function () use ($user, $examination, $start, $target, $days, $dailyMinutes, $pool) {
            StudyPlan::where('user_id', $user->id)->where('status', 'active')->update(['status' => 'archived']);
            $plan = StudyPlan::create([
                'user_id' => $user->id, 'examination_id' => $examination?->id,
                'title' => ($examination?->name_en ?? 'My') . ' study plan',
                'starts_on' => $start->toDateString(), 'target_date' => $target->toDateString(),
                'daily_minutes' => $dailyMinutes, 'status' => 'active', 'mode' => $this->ai->mode(),
            ]);
            $tasksPerDay = max(1, min(4, (int) round($dailyMinutes / 30)));
            $minutesEach = max(15, (int) round($dailyMinutes / $tasksPerDay));
            $types = ['learn', 'practice', 'revise', 'test'];
            $idx = 0;
            for ($d = 0; $d < $days; $d++) {
                $date = $start->addDays($d);
                $isTestDay = ($d + 1) % 7 === 0;
                for ($k = 0; $k < $tasksPerDay; $k++) {
                    $item = $pool[$idx % count($pool)];
                    $type = $isTestDay && $k === 0 ? 'test' : $types[($d + $k) % 3];
                    if ($item['weak'] && $type === 'learn') $type = 'revise';
                    $material = $item['topic_id']
                        ? StudyMaterial::where('status', 'published')->where('topic_id', $item['topic_id'])->first() : null;
                    $plan->tasks()->create([
                        'scheduled_on' => $date->toDateString(),
                        'subject_id' => $item['subject_id'], 'topic_id' => $item['topic_id'],
                        'title' => ucfirst($type) . ': ' . $item['label'],
                        'task_type' => $type, 'minutes' => $minutesEach,
                        'resource_url' => $type === 'test' ? '/student/practice-tests'
                            : ($material ? '/resources/' . $material->slug : '/student/materials'),
                        'description' => $item['weak']
                            ? "Weak topic ({$item['accuracy']}% accuracy) — revise notes, then practice questions."
                            : ($type === 'test' ? 'Timed practice test, then review every mistake.'
                                : 'Study the topic, make short notes, and attempt related questions.'),
                        'status' => 'pending',
                    ]);
                    $idx++;
                }
            }
            return $plan->fresh('tasks');
        });
    }

    public function progress(StudyPlan $plan): array
    {
        $total = $plan->tasks()->count();
        $done = $plan->tasks()->where('status', 'done')->count();
        return ['total' => $total, 'done' => $done,
            'percent' => $total ? round($done / $total * 100, 1) : 0.0];
    }
}
