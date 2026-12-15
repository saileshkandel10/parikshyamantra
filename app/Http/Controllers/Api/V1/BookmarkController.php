<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Course;
use App\Models\ExamTest;
use App\Models\LearningActivity;
use App\Models\StudyMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mobile Phase 7 bookmarks on the existing polymorphic `bookmarks`
 * table. API types material|course|article|test map to the stored
 * morph aliases study_material|course|article|exam_test (legacy
 * aliases are also accepted on input). POST toggles.
 */
class BookmarkController extends Controller
{
    use StudentQueries;

    /** API type => stored morph alias. */
    private const TYPES = [
        'material' => 'study_material',
        'study_material' => 'study_material',
        'course' => 'course',
        'article' => 'article',
        'test' => 'exam_test',
        'exam_test' => 'exam_test',
    ];

    private const API_TYPE = [
        'study_material' => 'material',
        'course' => 'course',
        'article' => 'article',
        'exam_test' => 'test',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate([
            'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
        ]);

        $page = Bookmark::where('user_id', $user->id)
            ->when($request->filled('type'),
                fn ($q) => $q->where('bookmarkable_type', self::TYPES[$request->input('type')]))
            ->whereIn('bookmarkable_type', array_keys(self::API_TYPE))
            ->latest('id')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        $items = $this->resolveItems($request, $page->getCollection());

        return ApiPresenter::paginated($page,
            fn (Bookmark $b) => $this->row($b, $items[$b->bookmarkable_type.':'.$b->bookmarkable_id] ?? null));
    }

    /** Toggle: creates when absent (201), removes when present (200). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'id' => ['nullable', 'integer'],
            'slug' => ['nullable', 'string', 'max:255'],
        ]);
        if (empty($data['id']) && empty($data['slug'])) {
            return ApiPresenter::error('Provide id or slug.', 422, [
                'errors' => ['id' => ['Provide id or slug.']],
            ]);
        }

        $user = $request->user();
        $alias = self::TYPES[$data['type']];
        $model = $this->findVisible($request, $alias, $data['id'] ?? null, $data['slug'] ?? null);
        if (! $model) {
            return ApiPresenter::error('Item not found.', 404);
        }

        $existing = Bookmark::where('user_id', $user->id)
            ->where('bookmarkable_type', $alias)
            ->where('bookmarkable_id', $model->id)->first();
        if ($existing) {
            $existing->delete();

            return ApiPresenter::ok([
                'bookmarked' => false,
                'bookmark' => null,
                'type' => self::API_TYPE[$alias],
                'bookmarkable_id' => $model->id,
            ]);
        }

        $bookmark = Bookmark::create([
            'user_id' => $user->id,
            'bookmarkable_type' => $alias,
            'bookmarkable_id' => $model->id,
        ]);
        LearningActivity::record($user, 'bookmarked', $model);

        $items = $this->resolveItems($request, collect([$bookmark]));

        return ApiPresenter::ok([
            'bookmarked' => true,
            'bookmark' => $this->row($bookmark,
                $items[$alias.':'.$model->id] ?? null),
            'type' => self::API_TYPE[$alias],
            'bookmarkable_id' => $model->id,
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $bookmark = Bookmark::where('user_id', $request->user()->id)->find($id);
        if (! $bookmark) {
            return ApiPresenter::error('Bookmark not found.', 404);
        }
        $bookmark->delete();

        return ApiPresenter::ok(['deleted' => true, 'bookmarked' => false, 'id' => $id]);
    }

    /** Only content the student can actually see may be bookmarked. */
    private function findVisible(Request $request, string $alias, ?int $id, ?string $slug): mixed
    {
        $user = $request->user();

        return match ($alias) {
            'study_material' => StudyMaterial::publiclyVisible()
                ->when($id, fn ($q) => $q->whereKey($id))
                ->when(! $id, fn ($q) => $q->where('slug', $slug))->first(),
            'course' => Course::where('status', 'published')
                ->when($id, fn ($q) => $q->whereKey($id))
                ->when(! $id, fn ($q) => $q->where('slug', $slug))->first(),
            'article' => Article::publiclyVisible()
                ->when($id, fn ($q) => $q->whereKey($id))
                ->when(! $id, fn ($q) => $q->where('slug', $slug))->first(),
            'exam_test' => $this->visibleTests($user)
                ->when($id, fn ($q) => $q->whereKey($id))
                ->when(! $id, fn ($q) => $q->where('slug', $slug))->first(),
            default => null,
        };
    }

    /** @return array<string, array> "alias:id" => presented item */
    private function resolveItems(Request $request, $bookmarks): array
    {
        $user = $request->user();
        $byType = $bookmarks->groupBy('bookmarkable_type');
        $out = [];

        if ($ids = $byType->get('study_material')?->pluck('bookmarkable_id')->all()) {
            foreach (StudyMaterial::with(['resourceCategory'])->whereIn('id', $ids)->get() as $m) {
                if ($m->isPubliclyVisible()) {
                    $out['study_material:'.$m->id] = ApiPresenter::material($m, $user);
                }
            }
        }
        if ($ids = $byType->get('course')?->pluck('bookmarkable_id')->all()) {
            $courses = Course::where('status', 'published')->whereIn('id', $ids)
                ->with(['teacher:id,name', 'owner:id,name', 'category'])
                ->withCount(['publishedLessons as lessons_count'])
                ->withSum(['publishedLessons as duration_minutes'], 'duration_minutes')->get();
            $enrollments = \App\Models\Enrollment::where('user_id', $user->id)
                ->whereIn('course_id', $ids)->whereIn('status', ['active', 'completed'])
                ->get()->keyBy('course_id');
            foreach ($courses as $c) {
                $out['course:'.$c->id] = ApiPresenter::course($c, $enrollments[$c->id] ?? null, $user);
            }
        }
        if ($ids = $byType->get('article')?->pluck('bookmarkable_id')->all()) {
            foreach (Article::with(['category', 'author:id,name'])->whereIn('id', $ids)->get() as $a) {
                if ($a->isPubliclyVisible()) {
                    $out['article:'.$a->id] = ApiPresenter::article($a);
                }
            }
        }
        if ($ids = $byType->get('exam_test')?->pluck('bookmarkable_id')->all()) {
            foreach ($this->visibleTests($user)->whereIn('id', $ids)
                ->with(['category'])->withCount('testQuestions')->get() as $t) {
                $out['exam_test:'.$t->id] = ApiPresenter::test($t, $user);
            }
        }

        return $out;
    }

    private function row(Bookmark $b, ?array $item): array
    {
        return [
            'id' => $b->id,
            'type' => self::API_TYPE[$b->bookmarkable_type] ?? $b->bookmarkable_type,
            'bookmarkable_type' => $b->bookmarkable_type,
            'bookmarkable_id' => (int) $b->bookmarkable_id,
            'slug' => $item['slug'] ?? null,
            'title' => $item['title'] ?? null,
            'title_en' => $item['title_en'] ?? null,
            'title_ne' => $item['title_ne'] ?? null,
            // False when the item was unpublished/deleted after bookmarking.
            'available' => $item !== null,
            'item' => $item,
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }
}
