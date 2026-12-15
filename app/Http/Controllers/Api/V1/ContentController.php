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
use App\Models\CmsPage;
use App\Models\Course;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\TeacherProfile;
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

    // ------------------------------------------------------------ CMS page

    /**
     * Published CMS page by slug (terms/privacy/about/help...).
     * Public route: the app needs terms/privacy before login.
     * `help` falls back to the seeded `faq` page when no help page exists.
     */
    public function page(string $slug): JsonResponse
    {
        $page = CmsPage::publiclyVisible()->where('slug', $slug)->first()
            ?? ($slug === 'help'
                ? CmsPage::publiclyVisible()->where('slug', 'faq')->first()
                : null);
        if (! $page) {
            return ApiPresenter::error('Page not found.', 404);
        }

        return ApiPresenter::ok([
            'id' => $page->id,
            'slug' => $page->slug,
            'title' => $page->title_en,
            'title_en' => $page->title_en,
            'title_ne' => $page->title_ne,
            'body' => $page->body_en,
            'body_en' => $page->body_en,
            'body_ne' => $page->body_ne,
            'template' => $page->template,
            'published_at' => $page->published_at?->toIso8601String(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ]);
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

    /**
     * Detailed student analytics (Mobile Phase 8) from the Phase 11
     * StudentAnalyticsService — every number from real attempt records.
     * Original keys kept; detailed keys added. Optional ?days=7|30|90
     * windows the detailed breakdowns (default: all time).
     */
    public function analytics(Request $request, StudentAnalyticsService $analytics): JsonResponse
    {
        $user = $request->user();
        $summary = $analytics->summary($user);
        $days = in_array((int) $request->input('days'), [7, 30, 90], true)
            ? (int) $request->input('days') : null;
        $detailed = $analytics->detailed($user, $days);

        $accuracyRow = fn (array $row, string $labelKey, string $idKey) => [
            $labelKey => $row['label'],
            $idKey => isset($row['key']) && is_numeric($row['key']) ? (int) $row['key'] : ($row['key'] ?? null),
            'accuracy' => $row['accuracy'],
            'attempted' => $row['attempted'],
            'correct' => $row['correct'],
            'incorrect' => $row['incorrect'],
            'unattempted' => $row['unattempted'] ?? null,
        ];

        $trend = collect($detailed['trend'])->map(fn ($row) => [
            'date' => $row['submitted_at'] ? substr($row['submitted_at'], 0, 10) : null,
            'percentage' => $row['percentage'],
            'rolling_avg' => $row['rolling_avg'] ?? null,
            'score' => $row['score'] ?? null,
            'test' => $row['test'],
            'attempt_id' => $row['attempt_id'],
            'submitted_at' => $row['submitted_at'],
        ])->values()->all();

        return ApiPresenter::ok([
            'subject_accuracy' => collect($detailed['subjects'])
                ->map(fn ($row) => $accuracyRow($row, 'subject', 'subject_id')
                    + ['trend' => $row['trend'] ?? null])
                ->values()->all(),
            'topic_accuracy' => collect($detailed['topics'])->map(fn ($row) => [
                'topic' => $row['label'],
                'topic_id' => $row['topic_id'],
                'subject' => $row['subject'],
                'subject_id' => $row['subject_id'],
                'accuracy' => $row['accuracy'],
                'attempted' => $row['attempted'],
                'correct' => $row['correct'],
                'incorrect' => $row['incorrect'],
                'severity' => $row['severity'] ?? null,
                'trend' => $row['trend'] ?? null,
            ])->values()->all(),
            'weak_topics' => collect($analytics->weakTopics($user, minAttempted: 1, limit: 10))->map(fn ($row) => [
                'topic' => $row['label'],
                'topic_id' => $row['topic_id'],
                'subject' => $row['subject'],
                'accuracy' => $row['accuracy'],
                'attempted' => $row['attempted'],
            ])->values()->all(),
            'difficulty_accuracy' => collect($detailed['difficulty'])->map(fn ($row) => [
                'difficulty' => $row['key'],
                'label' => $row['label'],
                'accuracy' => $row['accuracy'],
                'attempted' => $row['attempted'],
                'correct' => $row['correct'],
                'incorrect' => $row['incorrect'],
            ])->values()->all(),
            'trend' => $trend,
            'score_trend' => $trend,
            'average_score' => $summary['average_score'],
            'tests_attempted' => (int) $summary['tests_attempted'],
            'overall_accuracy' => $analytics->overallAccuracy($user),
            'learning_progress' => (float) $summary['learning_progress'],
            'streak' => (int) $summary['study_streak'],
            'revision_due' => $analytics->revisionDue($user),
            'time_per_question' => [
                'avg_seconds' => $detailed['time']['avg_seconds'],
                'avg_correct_seconds' => $detailed['time']['avg_correct_seconds'],
                'avg_incorrect_seconds' => $detailed['time']['avg_incorrect_seconds'],
                'fastest_seconds' => $detailed['time']['fastest_seconds'],
                'slowest_seconds' => $detailed['time']['slowest_seconds'],
                'timed_questions' => $detailed['time']['timed_questions'],
                'insight' => $detailed['time']['insight'],
            ],
            'negative_marks_lost' => $detailed['negative_mark_loss'],
            'negative_mark_loss' => $detailed['negative_mark_loss'],
            'improvement' => $detailed['improvement'],
            'consistency' => [
                'active_days_last_28' => $detailed['consistency']['active_days_last_28'],
                'active_days_per_week' => $detailed['consistency']['active_days_per_week'],
                'consistency_score' => $detailed['consistency']['consistency_score'],
                'streak' => $detailed['consistency']['streak'],
            ],
            'totals' => $detailed['totals'],
            'range_days' => $days,
        ]);
    }

    // -------------------------------------------------------------- search

    /**
     * Grouped search (Mobile Phase 3). Backward compatible: the original
     * courses/tests/materials/notices keys keep their shapes; categories,
     * examinations, subjects, teachers and articles are added. Max 10 per
     * group; empty q returns every group empty. Teachers are public +
     * verified profiles only and never expose email/phone/private data.
     */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->input('q', ''));
        $empty = [
            'categories' => [], 'examinations' => [], 'courses' => [],
            'subjects' => [], 'teachers' => [], 'materials' => [],
            'tests' => [], 'articles' => [], 'notices' => [],
        ];
        if ($q === '') {
            return ApiPresenter::ok($empty);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';

        $categories = ExaminationCategory::where('is_active', true)
            ->where(fn ($x) => $x->where('name_en', 'like', $like)
                ->orWhere('name_ne', 'like', $like)->orWhere('slug', 'like', $like))
            ->orderBy('sort_order')->orderBy('name_en')->limit(10)->get()
            ->map(fn (ExaminationCategory $c) => [
                'id' => $c->id, 'name' => $c->name_en, 'name_en' => $c->name_en,
                'name_ne' => $c->name_ne, 'slug' => $c->slug, 'icon' => $c->icon,
            ])->values()->all();

        $examinations = Examination::where('is_active', true)
            ->where(fn ($x) => $x->where('name_en', 'like', $like)
                ->orWhere('name_ne', 'like', $like)->orWhere('slug', 'like', $like)
                ->orWhere('description_en', 'like', $like))
            ->with(['category', 'examOrganization'])
            ->orderBy('sort_order')->orderBy('name_en')->limit(10)->get()
            ->map(fn (Examination $e) => [
                'id' => $e->id, 'slug' => $e->slug,
                'title' => $e->name_en, 'name' => $e->name_en, 'name_ne' => $e->name_ne,
                'category' => $e->category ? [
                    'id' => $e->category->id, 'name' => $e->category->name_en,
                    'name_ne' => $e->category->name_ne,
                ] : null,
                'organization' => $e->examOrganization?->name_en,
                'description' => $e->description_en,
            ])->values()->all();

        $courses = CataloguePresenter::publishedCourses()
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->limit(10)->get()
            ->map(fn (Course $c) => ApiPresenter::course($c))->values()->all();

        $subjects = Subject::where('is_active', true)
            ->where(fn ($x) => $x->where('name_en', 'like', $like)
                ->orWhere('name_ne', 'like', $like)->orWhere('slug', 'like', $like)
                ->orWhere('code', 'like', $like))
            ->orderBy('sort_order')->orderBy('name_en')->limit(10)->get()
            ->map(fn (Subject $s) => [
                'id' => $s->id, 'name' => $s->name_en, 'name_en' => $s->name_en,
                'name_ne' => $s->name_ne, 'slug' => $s->slug, 'code' => $s->code,
            ])->values()->all();

        $teachers = TeacherProfile::where('is_public', true)
            ->where(fn ($x) => $x->where('verification_status', 'verified')
                ->orWhere('is_verified', true))
            ->whereHas('user', fn ($u) => $u->where('status', 'active')
                ->where(fn ($x) => $x->where('name', 'like', $like)))
            ->orWhere(fn ($x) => $x->where('is_public', true)
                ->where(fn ($y) => $y->where('verification_status', 'verified')
                    ->orWhere('is_verified', true))
                ->whereHas('user', fn ($u) => $u->where('status', 'active'))
                ->where(fn ($y) => $y->where('headline_en', 'like', $like)
                    ->orWhere('headline_ne', 'like', $like)
                    ->orWhere('subjects', 'like', $like)
                    ->orWhereHas('specializations.subject',
                        fn ($s) => $s->where('name_en', 'like', $like)
                            ->orWhere('name_ne', 'like', $like))))
            ->with(['user:id,name,avatar_path,status', 'specializations.subject:id,name_en,name_ne'])
            ->limit(10)->get()
            ->map(function (TeacherProfile $t) {
                $subjectNames = $t->specializations
                    ->map(fn ($s) => $s->subject?->name_en)->filter()->values()->all();
                if ($subjectNames === [] && $t->subjects) {
                    $subjectNames = array_values(array_filter(array_map(
                        'trim', explode(',', (string) $t->subjects))));
                }

                return [
                    'id' => $t->id,
                    'slug' => $t->slug,
                    'name' => $t->user?->name,
                    'subject' => $subjectNames[0] ?? null,
                    'subjects' => $subjectNames,
                    'headline' => $t->headline_en ?? $t->headline,
                    'avatar_url' => $t->user?->avatar_url,
                ];
            })->values()->all();

        $materials = StudyMaterial::publiclyVisible()
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->with(['resourceCategory'])->limit(10)->get()
            ->map(fn (StudyMaterial $m) => ApiPresenter::material($m, $user))->values()->all();

        $tests = $this->visibleTests($user)
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->with(['category'])->withCount('testQuestions')->limit(10)->get()
            ->map(fn ($t) => ApiPresenter::test($t, $user))->values()->all();

        $articles = Article::publiclyVisible()
            ->where(fn ($x) => $x->where('title_en', 'like', $like)
                ->orWhere('title_ne', 'like', $like)
                ->orWhere('excerpt_en', 'like', $like))
            ->with(['category', 'author:id,name'])
            ->latest('published_at')->latest('id')->limit(10)->get()
            ->map(fn (Article $a) => ApiPresenter::article($a))->values()->all();

        $notices = $this->visibleNotices($user)
            ->where(fn ($x) => $x->where('title_en', 'like', $like)->orWhere('title_ne', 'like', $like))
            ->latest('published_at')->limit(10)->get()
            ->map(fn ($n) => ApiPresenter::notice($n))->values()->all();

        return ApiPresenter::ok([
            'categories' => $categories,
            'examinations' => $examinations,
            'courses' => $courses,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'materials' => $materials,
            'tests' => $tests,
            'articles' => $articles,
            'notices' => $notices,
        ]);
    }
}
