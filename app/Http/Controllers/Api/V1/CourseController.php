<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\EntitlementService;
use App\Domain\LMS\CourseProgressService;
use App\Domain\Public\CataloguePresenter;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Course;
use App\Models\CourseLesson;
use App\Models\Enrollment;
use App\Models\LearningActivity;
use App\Models\LessonProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CourseController extends Controller
{
    public function __construct(private CourseProgressService $progress) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = trim((string) $request->input('q', $request->input('search', '')));
        $page = CataloguePresenter::publishedCourses()
            ->when($search !== '', fn ($q) => $q->where(fn ($x) => $x
                ->where('title_en', 'like', '%'.$search.'%')
                ->orWhere('title_ne', 'like', '%'.$search.'%')
                ->orWhere('description_en', 'like', '%'.$search.'%')))
            ->when($request->filled('category_id'),
                fn ($q) => $q->where('examination_category_id', (int) $request->input('category_id')))
            ->when($request->filled('category'), fn ($q) => $q->whereHas('category',
                fn ($c) => is_numeric($request->input('category'))
                    ? $c->whereKey((int) $request->input('category'))
                    : $c->where('slug', $request->input('category'))))
            ->when($request->filled('examination_id'),
                fn ($q) => $q->where('examination_id', (int) $request->input('examination_id')))
            ->when($request->boolean('free'), fn ($q) => $q->where('access_type', 'free'))
            ->orderBy('sort_order')->latest('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        $enrollments = $this->enrollmentsFor($user->id, $page->getCollection()->pluck('id')->all());

        return ApiPresenter::paginated($page,
            fn (Course $c) => ApiPresenter::course($c, $enrollments[$c->id] ?? null, $user));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $course = Course::where('slug', $slug)->where('status', 'published')
            ->with(['teacher:id,name', 'owner:id,name', 'category',
                'publishedSections.lessons' => fn ($q) => $q->where('status', 'published'),
                'publishedLessons'])
            ->withCount(['publishedLessons as lessons_count'])
            ->withSum(['publishedLessons as duration_minutes'], 'duration_minutes')
            ->first();
        if (! $course) {
            return ApiPresenter::error('Course not found.', 404);
        }

        $this->progress->syncQuizLessons($user, $course);
        $enrollment = $this->enrollment($user->id, $course->id);
        $progress = LessonProgress::where('user_id', $user->id)
            ->whereIn('course_lesson_id', $course->publishedLessons->pluck('id'))
            ->pluck('status', 'course_lesson_id');

        $lessonRow = fn (CourseLesson $l) => ApiPresenter::lessonSummary(
            $l, $enrollment !== null, $progress[$l->id] ?? null);

        $data = ApiPresenter::course($course, $enrollment, $user);
        // No in-app checkout yet: paid courses are bought on the website.
        $data['locked'] = $course->access_type === 'paid' && $enrollment === null;
        $data['checkout_available'] = false;
        $data['checkout_url'] = $data['locked'] ? url('/student/cart') : null;
        $data['sections'] = $course->publishedSections->map(fn ($sec) => [
            'id' => $sec->id,
            'title' => $sec->title_en,
            'title_en' => $sec->title_en,
            'title_ne' => $sec->title_ne,
            'sort' => (int) $sec->sort_order,
            'lessons' => $sec->lessons->map($lessonRow)->values()->all(),
        ])->values()->all();
        $data['lessons'] = $course->publishedLessons->map($lessonRow)->values()->all();

        return ApiPresenter::ok($data);
    }

    public function myCourses(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = Enrollment::where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->whereHas('course', fn ($q) => $q->where('status', 'published'))
            ->with(['course.publishedLessons', 'course.teacher:id,name', 'course.owner:id,name', 'course.category'])
            ->latest('enrolled_at')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, function (Enrollment $e) use ($user) {
            $data = ApiPresenter::course($e->course, $e, $user);
            $completedIds = LessonProgress::where('user_id', $user->id)
                ->whereIn('course_lesson_id', $e->course->publishedLessons->pluck('id'))
                ->where('status', 'completed')->pluck('course_lesson_id')->all();
            $next = $e->course->publishedLessons
                ->first(fn ($l) => ! in_array($l->id, $completedIds, true));
            $data['next_lesson'] = $next ? [
                'id' => $next->id, 'title' => $next->title_en,
                'title_en' => $next->title_en, 'title_ne' => $next->title_ne,
                'type' => $next->lesson_type,
            ] : null;
            $data['enrollment_status'] = $e->status;
            $data['enrolled_at'] = $e->enrolled_at?->toIso8601String();
            $data['completed_lessons'] = count($completedIds);
            $data['total_lessons'] = $e->course->publishedLessons->count();

            return $data;
        });
    }

    public function enroll(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $course = Course::where('slug', $slug)->where('status', 'published')
            ->with(['teacher:id,name', 'owner:id,name', 'category'])
            ->withCount(['publishedLessons as lessons_count'])
            ->withSum(['publishedLessons as duration_minutes'], 'duration_minutes')
            ->first();
        if (! $course) {
            return ApiPresenter::error('Course not found.', 404);
        }

        if ($course->access_type === 'paid'
            && ! app(EntitlementService::class)->subscriptionFeature($user, 'all_courses')
            && ! $this->enrollment($user->id, $course->id)) {
            return ApiPresenter::error(
                'This is a paid course ('.($course->currency ?? 'NPR').' '.$course->price.'). Complete checkout on the website to enroll.',
                403,
                [
                    'enrolled' => false,
                    'locked' => true,
                    'price' => (float) ($course->price ?? 0),
                    'currency' => $course->currency ?? 'NPR',
                    'access_type' => $course->access_type,
                    // Honest: no in-app checkout exists yet.
                    'checkout_available' => false,
                    'checkout_url' => url('/student/cart'),
                ],
            );
        }

        $existing = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();
        if ($existing && $existing->status !== 'cancelled') {
            return ApiPresenter::ok([
                'enrolled' => true,
                'already_enrolled' => true,
                'progress' => (float) $existing->progress_percent,
                'course' => ApiPresenter::course($course, $existing, $user),
            ]);
        }

        $enrollment = $this->progress->enroll($user, $course);

        return ApiPresenter::ok([
            'enrolled' => true,
            'already_enrolled' => false,
            'progress' => (float) $enrollment->progress_percent,
            'course' => ApiPresenter::course($course, $enrollment, $user),
        ], 201);
    }

    // ------------------------------------------------------------ lessons

    public function lesson(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $lesson = CourseLesson::with('course')->where('status', 'published')->find($id);
        if (! $lesson || ! $lesson->course || $lesson->course->status !== 'published') {
            return ApiPresenter::error('Lesson not found.', 404);
        }
        $enrollment = $this->enrollment($user->id, $lesson->course_id);
        if (! $enrollment && ! $lesson->is_free_preview) {
            return ApiPresenter::error('Enroll in this course to view this lesson.', 403, [
                'checkout_url' => $lesson->course->access_type === 'paid' ? url('/student/cart') : null,
            ]);
        }
        $this->progress->syncQuizLessons($user, $lesson->course);
        $status = LessonProgress::where('user_id', $user->id)
            ->where('course_lesson_id', $lesson->id)->value('status');
        if ($enrollment && ! $status) {
            LessonProgress::create(['user_id' => $user->id, 'course_lesson_id' => $lesson->id, 'status' => 'in_progress']);
            LearningActivity::record($user, 'lesson_started', $lesson, ['course_id' => $lesson->course_id]);
            $status = 'in_progress';
        }

        return ApiPresenter::ok(ApiPresenter::lesson($lesson, $status));
    }

    public function completeLesson(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $lesson = CourseLesson::with('course')->where('status', 'published')->find($id);
        if (! $lesson || ! $lesson->course) {
            return ApiPresenter::error('Lesson not found.', 404);
        }
        $enrollment = $this->enrollment($user->id, $lesson->course_id);
        if (! $enrollment) {
            return ApiPresenter::error('Enroll in this course first.', 403);
        }
        $data = $request->validate(['watched_seconds' => ['nullable', 'integer', 'min:0']]);

        $row = LessonProgress::firstOrNew(['user_id' => $user->id, 'course_lesson_id' => $lesson->id]);
        $already = $row->status === 'completed';
        $row->fill([
            'status' => 'completed',
            'completed_at' => $row->completed_at ?? now(),
            'watched_seconds' => max((int) $row->watched_seconds, (int) ($data['watched_seconds'] ?? 0)),
        ])->save();
        if (! $already) {
            LearningActivity::record($user, 'lesson_completed', $lesson, ['course_id' => $lesson->course_id]);
        }
        $enrollment = $this->progress->refresh($enrollment);

        return ApiPresenter::ok([
            'completed' => true,
            'lesson_id' => $lesson->id,
            'progress' => (float) $enrollment->progress_percent,
        ]);
    }

    /** Signed-URL private lesson file (signature = authorization). */
    public function lessonFile(int $lesson)
    {
        $model = CourseLesson::where('status', 'published')->find($lesson);
        abort_unless($model && $model->file_path && Storage::disk('private')->exists($model->file_path), 404);

        return Storage::disk('private')->download($model->file_path);
    }

    private function enrollment(int $userId, int $courseId): ?Enrollment
    {
        return Enrollment::where('user_id', $userId)->where('course_id', $courseId)
            ->whereIn('status', ['active', 'completed'])->first();
    }

    /** @return array<int, Enrollment> keyed by course_id */
    private function enrollmentsFor(int $userId, array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        return Enrollment::where('user_id', $userId)->whereIn('course_id', $courseIds)
            ->whereIn('status', ['active', 'completed'])->get()->keyBy('course_id')->all();
    }
}
