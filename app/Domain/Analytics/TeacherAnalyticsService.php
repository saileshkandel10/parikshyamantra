<?php
namespace App\Domain\Analytics;

use App\Models\AssignmentSubmission;
use App\Models\AttemptQuestion;
use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\FinancialTransaction;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Teacher analytics — strictly the teacher's own courses/tests/earnings. */
class TeacherAnalyticsService
{
    public function forTeacher(User $teacher, ?int $days = null): array
    {
        $since = $days ? now()->subDays($days) : null;
        $courses = Course::where(fn ($q) => $q->where('teacher_id', $teacher->id)->orWhere('owner_user_id', $teacher->id))
            ->withCount(['enrollments as enrollments_count' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->orderByDesc('enrollments_count')->get();
        $courseIds = $courses->pluck('id');

        $courseRows = $courses->map(function (Course $c) use ($since) {
            $enrollments = Enrollment::where('course_id', $c->id)->whereIn('status', ['active', 'completed']);
            $lessonIds = $c->lessons()->where('status', 'published')->pluck('id');
            $completed = $lessonIds->isEmpty() ? 0 : LessonProgress::whereIn('course_lesson_id', $lessonIds)
                ->where('status', 'completed')->count();
            $possible = $lessonIds->count() * max(1, (clone $enrollments)->count());
            return [
                'id' => $c->id, 'title' => $c->title_en, 'status' => $c->status,
                'enrollments' => (clone $enrollments)->count(),
                'new_enrollments' => $since ? (clone $enrollments)->where('enrolled_at', '>=', $since)->count() : (clone $enrollments)->count(),
                'avg_progress' => ($v = (clone $enrollments)->avg('progress_percent')) !== null ? round((float) $v, 1) : null,
                'completion_rate' => $possible > 0 ? round($completed / $possible * 100, 1) : null,
                'lessons' => $lessonIds->count(),
            ];
        })->values()->all();

        // Enrollment trend (per day, last window or 30d)
        $trendDays = $days ?? 30;
        $trend = Enrollment::whereIn('course_id', $courseIds ?: [0])
            ->where('enrolled_at', '>=', now()->subDays($trendDays))
            ->selectRaw('DATE(enrolled_at) as d, COUNT(*) as c')->groupBy('d')->orderBy('d')
            ->get()->map(fn ($r) => ['date' => $r->d, 'count' => (int) $r->c])->all();

        $tests = ExamTest::where('created_by', $teacher->id)->orderBy('title_en')->get();
        $testRows = $tests->map(function (ExamTest $t) use ($since) {
            $attempts = ExamAttempt::where('exam_test_id', $t->id)->whereIn('status', ['submitted', 'auto_submitted'])
                ->when($since, fn ($q) => $q->where('submitted_at', '>=', $since));
            $total = (clone $attempts)->count();
            return ['id' => $t->id, 'title' => $t->title_en, 'status' => $t->status, 'attempts' => $total,
                'avg_score' => ($v = (clone $attempts)->avg('percentage')) !== null ? round((float) $v, 1) : null,
                'pass_rate' => $total ? round((clone $attempts)->where('passed', true)->count() / $total * 100, 1) : null];
        })->values()->all();

        // Question difficulty index for own tests (% correct per question)
        $difficulty = AttemptQuestion::whereHas('attempt', fn ($q) => $q->whereIn('status', ['submitted', 'auto_submitted'])
                ->whereHas('test', fn ($t) => $t->where('created_by', $teacher->id)))
            ->whereNotNull('answer')->whereNotNull('is_correct')
            ->selectRaw('question_id, COUNT(*) as attempted, SUM(is_correct) as correct, AVG(time_spent_seconds) as avg_time')
            ->groupBy('question_id')->havingRaw('COUNT(*) >= 3')->orderBy('correct')->limit(20)->get()
            ->map(fn ($r) => ['question_id' => $r->question_id, 'attempted' => (int) $r->attempted,
                'percent_correct' => round($r->correct / $r->attempted * 100, 1),
                'avg_time_seconds' => $r->avg_time ? round((float) $r->avg_time, 1) : null])->all();

        $engagement = [
            'lesson_completions' => LessonProgress::where('status', 'completed')
                ->whereHas('lesson', fn ($q) => $q->whereIn('course_id', $courseIds ?: [0]))
                ->when($since, fn ($q) => $q->where('completed_at', '>=', $since))->count(),
            'assignment_submissions' => AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds ?: [0]))
                ->when($since, fn ($q) => $q->where('submitted_at', '>=', $since))->count(),
            'live_classes' => LiveClass::whereIn('course_id', $courseIds ?: [0])
                ->when($since, fn ($q) => $q->where('starts_at', '>=', $since))->count(),
            'announcements' => CourseAnnouncement::whereIn('course_id', $courseIds ?: [0])
                ->when($since, fn ($q) => $q->where('created_at', '>=', $since))->count(),
        ];

        $earningsQuery = FinancialTransaction::where('beneficiary_user_id', $teacher->id)
            ->whereIn('type', ['teacher_earning', 'assistant_compensation']);
        $earningsByCourse = (clone $earningsQuery)->whereNotNull('course_id')
            ->selectRaw('course_id, SUM(amount) as total')->groupBy('course_id')->get()
            ->map(fn ($r) => ['course_id' => $r->course_id,
                'course' => $courses->firstWhere('id', $r->course_id)?->title_en ?? 'Course',
                'total' => round((float) $r->total, 2)])->values()->all();
        $earningsTrend = (clone $earningsQuery)->where('created_at', '>=', now()->subDays($trendDays))
            ->selectRaw('DATE(created_at) as d, SUM(amount) as total')->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => $r->d, 'total' => round((float) $r->total, 2)])->all();

        return [
            'range_days' => $days,
            'summary' => [
                'courses' => $courses->count(),
                'enrollments' => collect($courseRows)->sum('enrollments'),
                'tests' => $tests->count(),
                'attempts' => collect($testRows)->sum('attempts'),
                'earnings_total' => round((float) (clone $earningsQuery)->sum('amount'), 2),
                'earnings_period' => $since ? round((float) (clone $earningsQuery)->where('created_at', '>=', $since)->sum('amount'), 2) : null,
            ],
            'courses' => $courseRows,
            'enrollment_trend' => $trend,
            'tests' => $testRows,
            'question_difficulty' => $difficulty,
            'engagement' => $engagement,
            'earnings_by_course' => $earningsByCourse,
            'earnings_trend' => $earningsTrend,
        ];
    }
}
