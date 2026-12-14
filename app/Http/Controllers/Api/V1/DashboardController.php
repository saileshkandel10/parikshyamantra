<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Student\RecommendationService;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\LessonProgress;
use App\Models\LiveClass;
use App\Models\StudyMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use StudentQueries;

    public function __construct(
        private StudentAnalyticsService $analytics,
        private RecommendationService $recommendations,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->with(['course.publishedLessons', 'course.teacher:id,name', 'course.owner:id,name', 'course.category'])
            ->latest('enrolled_at')->limit(6)->get()
            ->filter(fn ($e) => $e->course && $e->course->status === 'published');

        $continueLearning = $enrollments->map(function (Enrollment $e) use ($user) {
            $lessons = $e->course->publishedLessons;
            $completedIds = LessonProgress::where('user_id', $user->id)
                ->whereIn('course_lesson_id', $lessons->pluck('id'))
                ->where('status', 'completed')->pluck('course_lesson_id')->all();
            $next = $lessons->first(fn ($l) => ! in_array($l->id, $completedIds, true));

            return [
                'course' => [
                    'id' => $e->course->id,
                    'slug' => $e->course->slug,
                    'title' => $e->course->title_en,
                    'title_en' => $e->course->title_en,
                    'title_ne' => $e->course->title_ne,
                    'thumbnail_url' => \App\Domain\Public\CataloguePresenter::publicImageUrl($e->course->thumbnail_path),
                ],
                'progress' => (float) $e->progress_percent,
                'next_lesson' => $next ? [
                    'id' => $next->id,
                    'title' => $next->title_en,
                    'title_en' => $next->title_en,
                    'title_ne' => $next->title_ne,
                    'type' => $next->lesson_type,
                    'duration_minutes' => $next->duration_minutes !== null ? (int) $next->duration_minutes : null,
                ] : null,
            ];
        })->values()->all();

        $upcomingTests = $this->visibleTests($user)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->with(['category'])->withCount('testQuestions')
            ->orderByRaw('starts_at is null')->orderBy('starts_at')->limit(6)->get()
            ->map(fn (ExamTest $t) => ApiPresenter::test($t, $user))->values()->all();

        $liveClasses = LiveClass::query()
            ->whereHas('course', fn ($q) => $q->where('status', 'published'))
            ->whereIn('status', ['scheduled', 'live'])
            ->where('ends_at', '>=', now())
            ->with(['course:id,title_en,title_ne,slug', 'host:id,name'])
            ->orderBy('starts_at')->limit(6)->get()
            ->map(fn (LiveClass $l) => ApiPresenter::liveClass($l, $user))->values()->all();

        $notices = $this->visibleNotices($user)
            ->orderByDesc('is_pinned')->latest('published_at')->limit(5)->get()
            ->map(fn ($n) => ApiPresenter::notice($n))->values()->all();

        return ApiPresenter::ok([
            'user' => ApiPresenter::user($user),
            'stats' => ApiPresenter::stats($this->analytics->summary($user)),
            'continue_learning' => $continueLearning,
            'upcoming_tests' => $upcomingTests,
            'live_classes' => $liveClasses,
            'notices' => $notices,
            'recommendations' => $this->recommendationList($request),
            'unread_notifications' => $user->unreadNotifications()->count(),
        ]);
    }

    /** Typed recommendation items; popular fallback when no goals set. */
    private function recommendationList(Request $request): array
    {
        $user = $request->user();
        $rec = $this->recommendations->forUser($user, 4);
        $items = [];

        foreach ($rec['courses'] as $x) {
            $x['item']->loadMissing(['teacher:id,name', 'owner:id,name', 'category']);
            $items[] = ['type' => 'course', 'reason' => $x['reason'],
                'item' => ApiPresenter::course($x['item'])];
        }
        foreach ($rec['tests'] as $x) {
            $x['item']->loadMissing(['category']);
            $items[] = ['type' => 'test', 'reason' => $x['reason'],
                'item' => ApiPresenter::test($x['item'], $user)];
        }
        foreach ($rec['materials'] as $x) {
            $x['item']->loadMissing(['resourceCategory']);
            $items[] = ['type' => 'material', 'reason' => $x['reason'],
                'item' => ApiPresenter::material($x['item'], $user)];
        }

        if ($items === []) {
            $enrolledIds = Enrollment::where('user_id', $user->id)->pluck('course_id')->all();
            $courses = \App\Domain\Public\CataloguePresenter::publishedCourses()
                ->whereNotIn('id', $enrolledIds)->latest('published_at')->latest('id')->limit(4)->get();
            foreach ($courses as $course) {
                $items[] = ['type' => 'course', 'reason' => 'Popular on ParikshyaMantra',
                    'item' => ApiPresenter::course($course)];
            }
            $tests = $this->visibleTests($user)->with(['category'])->withCount('testQuestions')
                ->latest('published_at')->limit(4)->get();
            foreach ($tests as $test) {
                $items[] = ['type' => 'test', 'reason' => 'Popular on ParikshyaMantra',
                    'item' => ApiPresenter::test($test, $user)];
            }
        }

        return $items;
    }
}
