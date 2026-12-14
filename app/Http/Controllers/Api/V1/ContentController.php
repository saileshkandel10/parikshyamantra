<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Content\NoticeDispatcher;
use App\Domain\Content\ResourceAccessService;
use App\Domain\Public\CataloguePresenter;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Article;
use App\Models\Course;
use App\Models\StudyMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class ContentController extends Controller
{
    use StudentQueries;

    // ---------------------------------------------------------- materials

    public function materials(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = StudyMaterial::publiclyVisible()
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($x) => $x
                ->where('title_en', 'like', '%'.$request->search.'%')
                ->orWhere('title_ne', 'like', '%'.$request->search.'%')))
            ->when($request->boolean('free'), fn ($q) => $q->where(fn ($x) => $x
                ->where('access_level', 'free')
                ->orWhere(fn ($y) => $y->whereNull('access_level')->where('access', 'free'))))
            ->with(['resourceCategory'])
            ->latest('published_at')->latest('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page,
            fn (StudyMaterial $m) => ApiPresenter::material($m, $user));
    }

    public function material(Request $request, string $slug): JsonResponse
    {
        $material = StudyMaterial::with(['resourceCategory', 'examination:id,name_en,slug', 'course:id,slug,title_en'])
            ->where('slug', $slug)->first();
        if (! $material || ! $material->isPubliclyVisible()) {
            return ApiPresenter::error('Material not found.', 404);
        }

        return ApiPresenter::ok(ApiPresenter::material($material, $request->user(), detail: true));
    }

    public function materialDownloadUrl(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $material = StudyMaterial::find($id);
        if (! $material || ! $material->isPubliclyVisible()) {
            return ApiPresenter::error('Material not found.', 404);
        }
        if (! app(ResourceAccessService::class)->canDownload($user, $material)) {
            $paid = $material->effectiveAccessLevel() === 'paid';

            return ApiPresenter::error(
                $paid
                    ? 'This is paid material. Purchase a package containing it or subscribe to download.'
                    : 'You do not have access to this material.',
                403,
                $paid ? ['checkout_url' => url('/student/cart')] : [],
            );
        }
        if (! $material->file_path && ! $material->external_url) {
            return ApiPresenter::error('No file is attached to this material.', 404);
        }

        $expires = now()->addMinutes(15);

        return ApiPresenter::ok([
            'url' => $material->file_path
                ? URL::temporarySignedRoute('resources.download.signed', $expires, ['material' => $material->id])
                : $material->external_url,
            'expires_at' => $material->file_path ? $expires->toIso8601String() : null,
        ]);
    }

    // ---------------------------------------------------- notices/articles

    public function notices(Request $request): JsonResponse
    {
        $page = $this->visibleNotices($request->user())
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($x) => $x
                ->where('title_en', 'like', '%'.$request->search.'%')
                ->orWhere('title_ne', 'like', '%'.$request->search.'%')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->orderByDesc('is_pinned')->latest('published_at')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, fn ($n) => ApiPresenter::notice($n, detail: true));
    }

    public function notice(Request $request, string $slug): JsonResponse
    {
        $notice = \App\Models\Notice::where('slug', $slug)->first();
        if (! $notice || ! NoticeDispatcher::visibleTo($notice, $request->user())) {
            return ApiPresenter::error('Notice not found.', 404);
        }

        return ApiPresenter::ok(ApiPresenter::notice($notice, detail: true));
    }

    public function articles(Request $request): JsonResponse
    {
        $type = $request->input('type', 'blog');
        if (! in_array($type, ['blog', 'current_affairs'], true)) {
            return ApiPresenter::error('Invalid article type.', 422, [
                'errors' => ['type' => ['Type must be blog or current_affairs.']],
            ]);
        }
        $page = Article::publiclyVisible()->where('type', $type)
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($x) => $x
                ->where('title_en', 'like', '%'.$request->search.'%')
                ->orWhere('title_ne', 'like', '%'.$request->search.'%')))
            ->with(['category', 'author:id,name'])
            ->orderByDesc('is_featured')
            ->orderByDesc($type === 'current_affairs' ? 'affairs_date' : 'published_at')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, fn (Article $a) => ApiPresenter::article($a));
    }

    public function article(Request $request, string $slug): JsonResponse
    {
        $article = Article::with(['category', 'author:id,name'])->where('slug', $slug)->first();
        if (! $article || ! $article->isPubliclyVisible()) {
            return ApiPresenter::error('Article not found.', 404);
        }
        $article->increment('views');

        return ApiPresenter::ok(ApiPresenter::article($article, detail: true));
    }

    // ------------------------------------------------------- notifications

    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()
            ->paginate(ApiPresenter::perPage($request->input('per_page'), 20));

        return ApiPresenter::paginated($page,
            fn ($n) => ApiPresenter::notification($n),
            ['unread_count' => $user->unreadNotifications()->count()]);
    }

    public function markNotificationRead(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $notification = $user->notifications()->whereKey($id)->first();
        if (! $notification) {
            return ApiPresenter::error('Notification not found.', 404);
        }
        $notification->markAsRead();

        return ApiPresenter::ok([
            'read' => true,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->unreadNotifications->markAsRead();

        return ApiPresenter::ok(['read' => true, 'unread_count' => 0]);
    }

    // ----------------------------------------------------------- analytics

    public function analytics(Request $request, StudentAnalyticsService $analytics): JsonResponse
    {
        $user = $request->user();
        $summary = $analytics->summary($user);

        return ApiPresenter::ok([
            'subject_accuracy' => collect($analytics->subjectPerformance($user))->map(fn ($row) => [
                'subject' => $row['label'],
                'subject_id' => (int) $row['key'],
                'accuracy' => $row['accuracy'],
                'attempted' => $row['attempted'],
                'correct' => $row['correct'],
                'incorrect' => $row['incorrect'],
            ])->values()->all(),
            'weak_topics' => collect($analytics->weakTopics($user, minAttempted: 1, limit: 10))->map(fn ($row) => [
                'topic' => $row['label'],
                'topic_id' => $row['topic_id'],
                'subject' => $row['subject'],
                'accuracy' => $row['accuracy'],
                'attempted' => $row['attempted'],
            ])->values()->all(),
            'trend' => collect($analytics->scoreTrend($user))->map(fn ($row) => [
                'date' => $row['submitted_at'] ? substr($row['submitted_at'], 0, 10) : null,
                'percentage' => $row['percentage'],
                'score' => $row['score'],
                'test' => $row['test'],
                'attempt_id' => $row['attempt_id'],
                'submitted_at' => $row['submitted_at'],
            ])->values()->all(),
            'average_score' => $summary['average_score'],
            'tests_attempted' => (int) $summary['tests_attempted'],
            'overall_accuracy' => $analytics->overallAccuracy($user),
            'learning_progress' => (float) $summary['learning_progress'],
            'streak' => (int) $summary['study_streak'],
        ]);
    }

    // -------------------------------------------------------------- search

    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            return ApiPresenter::ok([
                'courses' => [], 'tests' => [], 'materials' => [], 'notices' => [],
            ]);
        }
        $like = '%'.$q.'%';

        $courses = CataloguePresenter::publishedCourses()
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->limit(10)->get()
            ->map(fn (Course $c) => ApiPresenter::course($c))->values()->all();

        $tests = $this->visibleTests($user)
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->with(['category'])->withCount('testQuestions')->limit(10)->get()
            ->map(fn ($t) => ApiPresenter::test($t, $user))->values()->all();

        $materials = StudyMaterial::publiclyVisible()
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->with(['resourceCategory'])->limit(10)->get()
            ->map(fn (StudyMaterial $m) => ApiPresenter::material($m, $user))->values()->all();

        $notices = $this->visibleNotices($user)
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->latest('published_at')->limit(10)->get()
            ->map(fn ($n) => ApiPresenter::notice($n))->values()->all();

        return ApiPresenter::ok([
            'courses' => $courses,
            'tests' => $tests,
            'materials' => $materials,
            'notices' => $notices,
        ]);
    }
}
