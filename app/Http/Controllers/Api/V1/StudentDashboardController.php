<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Public\CataloguePresenter;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Article;
use App\Models\AttemptQuestion;
use App\Models\Enrollment;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationSchedule;
use App\Models\ExamAttempt;
use App\Models\ExamTest;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\StudentExamGoal;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mobile Phase 3: GET /api/v1/student/dashboard — one aggregate payload
 * for the student home screen. Every value is computed from real
 * records (no invented content); empty states are empty lists / nulls.
 *
 * Formulas (also in docs/API.md):
 * - Goal progress_percent: mean `percentage` of submitted/auto-submitted
 *   attempts on tests whose examination_category_id is the goal category
 *   OR whose examination belongs to that category; 0 when none.
 * - Examinations have no status/exam_date columns: "published" = is_active,
 *   and upcoming_exam is the earliest future-dated signal in the goal
 *   category — a published test's starts_at, an applicable institution
 *   ExaminationSchedule starts_at (via its test's examination), or the
 *   goal's own future target_date.
 * - learning_time_minutes: round((lesson_progress.watched_seconds +
 *   attempt_questions.time_spent_seconds over submitted attempts) / 60);
 *   when both are 0 it falls back to submitted-attempt wall-clock
 *   duration (submitted_at - started_at, each capped at 4 hours).
 * - Enrolled course progress: completed published lessons / total
 *   published lessons when the course has lessons, else the stored
 *   enrollment progress_percent.
 *
 * Partial failure isolation: each top-level section is built in its own
 * try/catch. A failing section returns its empty-state default and an
 * entry in section_errors; the rest of the payload still succeeds.
 */
class StudentDashboardController extends Controller
{
    use StudentQueries;

    public function __construct(private StudentAnalyticsService $analytics) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $errors = [];

        $section = function (string $name, mixed $default, callable $build) use (&$errors) {
            try {
                return $build();
            } catch (Throwable $e) {
                Log::warning('student dashboard section failed', [
                    'section' => $name, 'error' => $e->getMessage(),
                ]);
                $errors[$name] = 'This section is temporarily unavailable.';

                return $default;
            }
        };

        // Daily quiz + enrolled courses first: preparation.next_action
        // is derived from their (possibly defaulted) results.
        $dailyQuiz = $section('daily_quiz',
            ['available' => false, 'completed_today' => false, 'test' => null],
            fn () => $this->dailyQuiz($user));
        $enrolled = $section('enrolled_courses', [],
            fn () => $this->enrolledCourses($user));

        $data = [
            'student' => $section('student', [
                'name' => null, 'avatar_url' => null, 'goal_label' => null,
                'preparation_level' => null, 'preferred_language' => null,
                'onboarding_completed' => false,
            ], fn () => $this->student($user)),
            'preparation' => $section('preparation',
                ['goals' => [], 'next_action' => null],
                fn () => $this->preparation($user, $dailyQuiz, $enrolled)),
            'quick_stats' => $section('quick_stats', [
                'tests_attempted' => 0, 'average_score_percent' => null,
                'accuracy_percent' => null, 'study_streak_days' => 0,
                'learning_time_minutes' => 0,
            ], fn () => $this->quickStats($user)),
            'recommended_examinations' => $section('recommended_examinations', [],
                fn () => $this->recommendedExaminations($user)),
            'enrolled_courses' => $enrolled,
            'daily_quiz' => $dailyQuiz,
            'current_affairs' => $section('current_affairs', [],
                fn () => $this->currentAffairs()),
            'upcoming_activities' => $section('upcoming_activities', [],
                fn () => $this->upcomingActivities($user)),
            'notifications' => $section('notifications', ['unread_count' => 0],
                fn () => ['unread_count' => $user->unreadNotifications()->count()]),
            'popular_searches' => $section('popular_searches', [],
                fn () => $this->popularSearches($user)),
            'section_errors' => (object) $errors,
        ];

        return ApiPresenter::ok($data);
    }

    // ------------------------------------------------------------- student

    private function student(User $user): array
    {
        $goal = $this->goalRows($user)->first();
        $prefs = is_array($user->study_preferences) ? $user->study_preferences : [];

        return [
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'goal_label' => $goal
                ? ($goal->examination?->name_en ?? $goal->category?->name_en)
                : null,
            'preparation_level' => $prefs['preparation_level'] ?? null,
            'preferred_language' => $user->preferred_language ?? 'en',
            'onboarding_completed' => $user->onboarding_completed_at !== null,
        ];
    }

    /** @return Collection<int, StudentExamGoal> primary first */
    private function goalRows(User $user): Collection
    {
        return StudentExamGoal::where('user_id', $user->id)
            ->with(['category', 'examination.category', 'examination.examOrganization'])
            ->orderByDesc('is_primary')->orderBy('id')->get();
    }

    /**
     * Goal categories deduped by category id (examination-specific goals
     * contribute their examination's category).
     *
     * @return Collection<int, array{category: ExaminationCategory, goals: Collection}>
     */
    private function goalCategories(User $user): Collection
    {
        $byCategory = [];
        foreach ($this->goalRows($user) as $goal) {
            $category = $goal->category ?? $goal->examination?->category;
            if (! $category) {
                continue;
            }
            $byCategory[$category->id] ??= ['category' => $category, 'goals' => collect()];
            $byCategory[$category->id]['goals']->push($goal);
        }

        return collect(array_values($byCategory));
    }

    // --------------------------------------------------------- preparation

    private function preparation(User $user, array $dailyQuiz, array $enrolled): array
    {
        $goals = $this->goalCategories($user)->map(function (array $row) use ($user) {
            $category = $row['category'];

            return [
                'id' => $category->id,
                'name' => $category->name_en,
                'name_ne' => $category->name_ne,
                'slug' => $category->slug,
                'progress_percent' => $this->goalProgress($user, $category),
                'upcoming_exam' => $this->upcomingExam($user, $category, $row['goals']),
            ];
        })->values()->all();

        return [
            'goals' => $goals,
            'next_action' => $this->nextAction($user, $dailyQuiz, $enrolled),
        ];
    }

    private function goalProgress(User $user, ExaminationCategory $category): float
    {
        $avg = ExamAttempt::where('user_id', $user->id)
            ->whereIn('status', ['submitted', 'auto_submitted'])
            ->whereHas('test', fn ($q) => $q
                ->where('examination_category_id', $category->id)
                ->orWhereHas('examination',
                    fn ($e) => $e->where('examination_category_id', $category->id)))
            ->avg('percentage');

        return $avg === null ? 0.0 : round((float) $avg, 1);
    }

    private function upcomingExam(User $user, ExaminationCategory $category, Collection $goals): ?array
    {
        $candidates = [];

        $tests = $this->visibleTests($user)
            ->whereNotNull('starts_at')->where('starts_at', '>', now())
            ->where(fn ($q) => $q->where('examination_category_id', $category->id)
                ->orWhereHas('examination',
                    fn ($e) => $e->where('examination_category_id', $category->id)))
            ->with(['examination.examOrganization', 'organization'])
            ->orderBy('starts_at')->limit(5)->get();
        foreach ($tests as $test) {
            $exam = $test->examination;
            $candidates[] = [
                'at' => $test->starts_at,
                'payload' => [
                    'id' => $exam?->id ?? $test->id,
                    'title' => $exam?->name_en ?? $test->title_en,
                    'slug' => $exam?->slug ?? $test->slug,
                    'exam_date' => $test->starts_at->toIso8601String(),
                    'organization' => $exam?->examOrganization?->name_en
                        ?? $test->organization?->name,
                ],
            ];
        }

        $orgIds = $user->activeOrganizations()->pluck('organizations.id');
        if ($orgIds->isNotEmpty()) {
            $groupIds = $user->studentGroups()->pluck('student_groups.id');
            $schedules = ExaminationSchedule::whereIn('organization_id', $orgIds)
                ->where('status', 'scheduled')->where('starts_at', '>', now())
                ->where(fn ($q) => $q->whereNull('student_group_id')
                    ->orWhereIn('student_group_id', $groupIds))
                ->whereHas('test.examination',
                    fn ($e) => $e->where('examination_category_id', $category->id))
                ->with(['organization', 'test.examination.examOrganization'])
                ->orderBy('starts_at')->limit(5)->get();
            foreach ($schedules as $schedule) {
                $exam = $schedule->test?->examination;
                if (! $exam) {
                    continue;
                }
                $candidates[] = [
                    'at' => $schedule->starts_at,
                    'payload' => [
                        'id' => $exam->id,
                        'title' => $exam->name_en,
                        'slug' => $exam->slug,
                        'exam_date' => $schedule->starts_at->toIso8601String(),
                        'organization' => $exam->examOrganization?->name_en
                            ?? $schedule->organization?->name,
                    ],
                ];
            }
        }

        foreach ($goals as $goal) {
            if ($goal->target_date && $goal->target_date->gte(now()->startOfDay())) {
                $exam = $goal->examination;
                $candidates[] = [
                    'at' => $goal->target_date->copy()->startOfDay(),
                    'payload' => [
                        'id' => $exam?->id ?? $category->id,
                        'title' => $exam?->name_en ?? $category->name_en,
                        'slug' => $exam?->slug ?? $category->slug,
                        'exam_date' => $goal->target_date->format('Y-m-d'),
                        'organization' => $exam?->examOrganization?->name_en,
                    ],
                ];
            }
        }

        if ($candidates === []) {
            return null;
        }
        usort($candidates, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $candidates[0]['payload'];
    }

    /** Rule-based: daily quiz pending > continue course > free mock. */
    private function nextAction(User $user, array $dailyQuiz, array $enrolled): ?array
    {
        if (($dailyQuiz['available'] ?? false) && ! ($dailyQuiz['completed_today'] ?? false)
            && ! empty($dailyQuiz['test']['slug'])) {
            return [
                'type' => 'daily_quiz',
                'label' => "Take today's daily quiz",
                'label_ne' => 'आजको दैनिक क्विज लिनुहोस्',
                'target_slug' => $dailyQuiz['test']['slug'],
            ];
        }

        foreach ($enrolled as $course) {
            if (($course['progress_percent'] ?? 100) < 100) {
                return [
                    'type' => 'continue_course',
                    'label' => 'Continue '.$course['title'],
                    'label_ne' => 'कोर्स जारी राख्नुहोस्',
                    'target_slug' => $course['slug'],
                ];
            }
        }

        $mock = $this->visibleTests($user)
            ->where('access_type', 'free')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->when(! empty($dailyQuiz['test']['slug']),
                fn ($q) => $q->where('slug', '!=', $dailyQuiz['test']['slug']))
            ->orderByRaw("case when test_type = 'mock' then 0 else 1 end")
            ->latest('published_at')->latest('id')->first();
        if ($mock) {
            return [
                'type' => 'free_mock',
                'label' => 'Start a free mock test',
                'label_ne' => 'निःशुल्क मक परीक्षा सुरु गर्नुहोस्',
                'target_slug' => $mock->slug,
            ];
        }

        return null;
    }

    // ---------------------------------------------------------- quick stats

    private function quickStats(User $user): array
    {
        $summary = $this->analytics->summary($user);

        $watched = (int) LessonProgress::where('user_id', $user->id)->sum('watched_seconds');
        $timed = (int) AttemptQuestion::whereHas('attempt', fn ($q) => $q
            ->where('user_id', $user->id)
            ->whereIn('status', ['submitted', 'auto_submitted']))
            ->sum('time_spent_seconds');
        $seconds = $watched + $timed;
        if ($seconds === 0) {
            $seconds = ExamAttempt::where('user_id', $user->id)
                ->whereIn('status', ['submitted', 'auto_submitted'])
                ->whereNotNull('started_at')->whereNotNull('submitted_at')
                ->get(['started_at', 'submitted_at'])
                ->sum(fn ($a) => max(0, min(4 * 3600,
                    $a->submitted_at->getTimestamp() - $a->started_at->getTimestamp())));
        }

        return [
            'tests_attempted' => (int) $summary['tests_attempted'],
            'average_score_percent' => $summary['average_score'] !== null
                ? (float) $summary['average_score'] : null,
            'accuracy_percent' => $this->analytics->overallAccuracy($user),
            'study_streak_days' => (int) $summary['study_streak'],
            'learning_time_minutes' => (int) round($seconds / 60),
        ];
    }

    // ------------------------------------------------- recommended examinations

    private function recommendedExaminations(User $user): array
    {
        $goalCategoryIds = $this->goalCategories($user)
            ->map(fn ($row) => $row['category']->id)->all();

        $query = Examination::where('is_active', true)
            ->with(['category', 'examOrganization']);
        $examinations = collect();
        if ($goalCategoryIds !== []) {
            $examinations = (clone $query)
                ->whereIn('examination_category_id', $goalCategoryIds)
                ->orderBy('sort_order')->orderBy('name_en')->limit(6)->get();
        }
        if ($examinations->isEmpty()) {
            $examinations = $query->latest('created_at')->latest('id')->limit(6)->get();
        }
        if ($examinations->isEmpty()) {
            return [];
        }

        $ids = $examinations->pluck('id')->all();
        $materialCounts = StudyMaterial::publiclyVisible()
            ->whereIn('examination_id', $ids)
            ->selectRaw('examination_id, count(*) as c')->groupBy('examination_id')
            ->pluck('c', 'examination_id');
        $testCounts = ExamTest::where('status', 'published')
            ->whereNotNull('published_version_id')->whereIn('examination_id', $ids)
            ->selectRaw('examination_id, count(*) as c')->groupBy('examination_id')
            ->pluck('c', 'examination_id');

        return $examinations->map(fn (Examination $e) => [
            'id' => $e->id,
            'slug' => $e->slug,
            'title' => $e->name_en,
            'category' => $e->category ? [
                'id' => $e->category->id,
                'name' => $e->category->name_en,
                'name_ne' => $e->category->name_ne,
            ] : null,
            'organization' => $e->examOrganization?->name_en,
            'description' => $e->description_en,
            'resources_count' => (int) ($materialCounts[$e->id] ?? 0)
                + (int) ($testCounts[$e->id] ?? 0),
        ])->values()->all();
    }

    // ------------------------------------------------------ enrolled courses

    private function enrolledCourses(User $user): array
    {
        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->with(['course.publishedLessons', 'course.teacher:id,name', 'course.owner:id,name'])
            ->latest('enrolled_at')->latest('id')->limit(6)->get()
            ->filter(fn ($e) => $e->course && $e->course->status === 'published');

        return $enrollments->map(function (Enrollment $e) use ($user) {
            $lessons = $e->course->publishedLessons;
            $progressRows = $lessons->isEmpty() ? collect()
                : LessonProgress::where('user_id', $user->id)
                    ->whereIn('course_lesson_id', $lessons->pluck('id'))
                    ->where('status', 'completed')->get();
            $completedIds = $progressRows->pluck('course_lesson_id')->all();
            $progress = $lessons->isNotEmpty()
                ? round(count($completedIds) / $lessons->count() * 100, 1)
                : (float) $e->progress_percent;

            // Last completed lesson (by completion time), else next lesson.
            $lastCompletedId = $progressRows
                ->sortByDesc(fn ($p) => $p->completed_at?->getTimestamp() ?? 0)
                ->first()?->course_lesson_id;
            $lastLesson = $lastCompletedId
                ? $lessons->firstWhere('id', $lastCompletedId)
                : $lessons->first(fn ($l) => ! in_array($l->id, $completedIds, true));

            return [
                'slug' => $e->course->slug,
                'title' => $e->course->title_en,
                'teacher_name' => $e->course->teacher?->name ?? $e->course->owner?->name,
                'progress_percent' => (float) $progress,
                'last_lesson_title' => $lastLesson?->title_en,
                'thumbnail_url' => CataloguePresenter::publicImageUrl($e->course->thumbnail_path),
            ];
        })->values()->all();
    }

    // ------------------------------------------------------------ daily quiz

    private function dailyQuiz(User $user): array
    {
        $base = fn () => $this->visibleTests($user)
            ->where('access_type', 'free')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->withCount('testQuestions')
            ->latest('published_at')->latest('id');

        $test = $base()
            ->where(fn ($q) => $q->where('slug', 'like', '%daily%')
                ->orWhere('title_en', 'like', '%daily%')
                ->orWhere('title_ne', 'like', '%दैनिक%'))
            ->first()
            ?? $base()->where('test_type', 'practice')->first();

        if (! $test) {
            return ['available' => false, 'completed_today' => false, 'test' => null];
        }

        $completedToday = ExamAttempt::where('user_id', $user->id)
            ->where('exam_test_id', $test->id)
            ->whereIn('status', ['submitted', 'auto_submitted'])
            ->whereBetween('submitted_at', [now()->startOfDay(), now()->endOfDay()])
            ->exists();

        // Difficulty is not a test column: modal difficulty of its questions.
        $difficulty = $test->testQuestions()
            ->join('questions', 'questions.id', '=', 'test_questions.question_id')
            ->whereNotNull('questions.difficulty')
            ->selectRaw('questions.difficulty as d, count(*) as c')
            ->groupBy('questions.difficulty')->orderByDesc('c')
            ->value('d');

        return [
            'available' => true,
            'completed_today' => $completedToday,
            'test' => [
                'slug' => $test->slug,
                'title' => $test->title_en,
                'question_count' => (int) $test->test_questions_count,
                'duration_minutes' => $test->duration_minutes !== null
                    ? (int) $test->duration_minutes : null,
                'difficulty' => $difficulty,
                'is_free' => true,
            ],
        ];
    }

    // -------------------------------------------------------- current affairs

    private function currentAffairs(): array
    {
        return Article::publiclyVisible()->where('type', 'current_affairs')
            ->with(['category'])
            ->latest('published_at')->latest('id')->limit(5)->get()
            ->map(fn (Article $a) => [
                'slug' => $a->slug,
                'title' => $a->title_en,
                'category' => $a->category?->name_en,
                'published_at' => $a->published_at?->toIso8601String(),
                'excerpt' => $a->excerpt_en
                    ?: ($a->body_en ? Str::limit(trim(strip_tags($a->body_en)), 160) : null),
            ])->values()->all();
    }

    // ---------------------------------------------------- upcoming activities

    private function upcomingActivities(User $user): array
    {
        $items = [];

        $liveClasses = LiveClass::query()
            ->whereHas('course', fn ($q) => $q->where('status', 'published'))
            ->whereIn('status', ['scheduled', 'live'])
            ->where('starts_at', '>', now())
            ->with(['course:id,slug'])
            ->orderBy('starts_at')->limit(5)->get();
        foreach ($liveClasses as $live) {
            $items[] = [
                'type' => 'live_class',
                'title' => $live->title_en,
                'starts_at' => $live->starts_at->toIso8601String(),
                '_at' => $live->starts_at->getTimestamp(),
                'target_slug' => $live->course?->slug,
            ];
        }

        $tests = $this->visibleTests($user)
            ->whereNotNull('starts_at')->where('starts_at', '>', now())
            ->orderBy('starts_at')->limit(5)->get();
        foreach ($tests as $test) {
            $items[] = [
                'type' => 'mock_test',
                'title' => $test->title_en,
                'starts_at' => $test->starts_at->toIso8601String(),
                '_at' => $test->starts_at->getTimestamp(),
                'target_slug' => $test->slug,
            ];
        }

        $orgIds = $user->activeOrganizations()->pluck('organizations.id');
        if ($orgIds->isNotEmpty()) {
            $groupIds = $user->studentGroups()->pluck('student_groups.id');
            $schedules = ExaminationSchedule::whereIn('organization_id', $orgIds)
                ->where('status', 'scheduled')->where('starts_at', '>', now())
                ->where(fn ($q) => $q->whereNull('student_group_id')
                    ->orWhereIn('student_group_id', $groupIds))
                ->with(['test:id,slug'])
                ->orderBy('starts_at')->limit(5)->get();
            foreach ($schedules as $schedule) {
                $items[] = [
                    'type' => 'schedule',
                    'title' => $schedule->title,
                    'starts_at' => $schedule->starts_at->toIso8601String(),
                    '_at' => $schedule->starts_at->getTimestamp(),
                    'target_slug' => $schedule->test?->slug,
                ];
            }
        }

        usort($items, fn ($a, $b) => $a['_at'] <=> $b['_at']);

        return collect(array_slice($items, 0, 5))
            ->map(fn ($i) => collect($i)->except('_at')->all())
            ->values()->all();
    }

    // ------------------------------------------------------- popular searches

    private function popularSearches(User $user): array
    {
        $names = collect()
            ->merge($this->goalCategories($user)->map(fn ($r) => $r['category']->name_en))
            ->merge(ExaminationCategory::where('is_active', true)
                ->orderBy('sort_order')->orderBy('name_en')->limit(5)->pluck('name_en'))
            ->merge(CataloguePresenter::publishedCourses()
                ->latest('published_at')->latest('id')->limit(5)->pluck('title_en'))
            ->merge(Examination::where('is_active', true)
                ->orderBy('sort_order')->orderBy('name_en')->limit(5)->pluck('name_en'));

        return $names->filter()->unique()->take(8)->values()->all();
    }
}
