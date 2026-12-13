<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationReference;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public examination directory (SEO). Only ACTIVE records are visible and
 * only PUBLISHED + CURRENT syllabus versions are shown; inactive, draft,
 * archived or trashed content returns 404 / is excluded.
 */
class ExaminationDirectoryController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = ExaminationCategory::active()
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->active()
                ->withCount(['examinations' => fn ($e) => $e->active()])])
            ->withCount(['examinations' => fn ($e) => $e->active()])
            ->orderBy('sort_order')->orderBy('name_en')
            ->get()
            ->map(fn (ExaminationCategory $category) => [
                'name_en' => $category->name_en,
                'name_ne' => $category->name_ne,
                'slug' => $category->slug,
                'description_en' => $category->description_en,
                'examinations_count' => $category->examinations_count,
                'children' => $category->children->map(fn ($child) => [
                    'name_en' => $child->name_en,
                    'name_ne' => $child->name_ne,
                    'slug' => $child->slug,
                    'examinations_count' => $child->examinations_count,
                ])->values()->all(),
            ])->values()->all();

        $examinations = $this->publicExaminations($request)
            ->paginate(12)->withQueryString()
            ->through(fn (Examination $exam) => $this->presentExamination($exam));

        return Inertia::render('Public/Examinations/Index', [
            'categories' => $categories,
            'examinations' => $examinations,
            'filters' => $request->only(['search', 'category']),
        ]);
    }

    public function category(Request $request, string $slug): Response
    {
        $category = ExaminationCategory::active()->where('slug', $slug)->firstOrFail();
        $category->load(['parent' => fn ($q) => $q->active(),
            'children' => fn ($q) => $q->active()->withCount(['examinations' => fn ($e) => $e->active()])]);

        $request->merge(['category' => $slug]);
        $examinations = $this->publicExaminations($request, includeDescendantsOf: $category)
            ->paginate(12)->withQueryString()
            ->through(fn (Examination $exam) => $this->presentExamination($exam));

        return Inertia::render('Public/Examinations/Category', [
            'category' => [
                'name_en' => $category->name_en,
                'name_ne' => $category->name_ne,
                'slug' => $category->slug,
                'description_en' => $category->description_en,
                'description_ne' => $category->description_ne,
                'parent' => $category->parent ? [
                    'name_en' => $category->parent->name_en,
                    'slug' => $category->parent->slug,
                ] : null,
                'children' => $category->children->map(fn ($child) => [
                    'name_en' => $child->name_en,
                    'name_ne' => $child->name_ne,
                    'slug' => $child->slug,
                    'examinations_count' => $child->examinations_count,
                ])->values()->all(),
            ],
            'examinations' => $examinations,
            'filters' => $request->only(['search']),
        ]);
    }

    public function show(string $slug): Response
    {
        $examination = Examination::active()
            ->where('slug', $slug)
            ->whereHas('category', fn ($q) => $q->active())
            ->with([
                'category',
                'examOrganization' => fn ($q) => $q->active(),
                'levels' => fn ($q) => $q->active(),
                'references' => fn ($q) => $q->active(),
            ])
            ->firstOrFail();

        $versions = SyllabusVersion::query()
            ->where('examination_id', $examination->id)
            ->where('status', 'published')
            ->where('is_current', true)
            ->active()
            ->with([
                'examLevel' => fn ($q) => $q->active(),
                'subjects' => fn ($q) => $q->active(),
                'references' => fn ($q) => $q->active(),
                'items' => fn ($q) => $q->active()->with(['subject' => fn ($s) => $s->active(),
                    'topic' => fn ($t) => $t->active(), 'subtopic' => fn ($s) => $s->active()]),
            ])
            ->orderBy('sort_order')
            ->get();

        return Inertia::render('Public/Examinations/Show', [
            'examination' => [
                ...$this->presentExamination($examination),
                'description_en' => $examination->description_en,
                'description_ne' => $examination->description_ne,
                'category' => [
                    'name_en' => $examination->category->name_en,
                    'name_ne' => $examination->category->name_ne,
                    'slug' => $examination->category->slug,
                ],
                'organization' => $examination->examOrganization ? [
                    'name_en' => $examination->examOrganization->name_en,
                    'name_ne' => $examination->examOrganization->name_ne,
                    'type' => $examination->examOrganization->type,
                    'website' => $examination->examOrganization->website,
                ] : null,
                'levels' => $examination->levels->map(fn ($level) => [
                    'type' => $level->type,
                    'name_en' => $level->name_en,
                    'name_ne' => $level->name_ne,
                    'code' => $level->code,
                    'qualification_en' => $level->qualification_en,
                    'qualification_ne' => $level->qualification_ne,
                    'description_en' => $level->description_en,
                ])->values()->all(),
                'references' => $examination->references
                    ->map(fn (ExaminationReference $ref) => $this->presentReference($ref))->values()->all(),
            ],
            'syllabusVersions' => $versions->map(fn (SyllabusVersion $version) => [
                'title_en' => $version->title_en,
                'title_ne' => $version->title_ne,
                'version_label' => $version->version_label,
                'effective_from_bs' => $version->effective_from_bs,
                'effective_from_ad' => $version->effective_from_ad?->format('Y-m-d'),
                'description_en' => $version->description_en,
                'description_ne' => $version->description_ne,
                'level' => $version->examLevel ? [
                    'name_en' => $version->examLevel->name_en,
                    'name_ne' => $version->examLevel->name_ne,
                    'type' => $version->examLevel->type,
                ] : null,
                'subjects' => $version->subjects->map(fn ($subject) => [
                    'name_en' => $subject->name_en,
                    'name_ne' => $subject->name_ne,
                    'code' => $subject->code,
                    'full_marks' => $subject->pivot->full_marks !== null ? (float) $subject->pivot->full_marks : null,
                    'pass_marks' => $subject->pivot->pass_marks !== null ? (float) $subject->pivot->pass_marks : null,
                    'weightage' => $subject->pivot->weightage !== null ? (float) $subject->pivot->weightage : null,
                ])->values()->all(),
                'items' => $this->itemTree($version->items),
                'references' => $version->references
                    ->map(fn (ExaminationReference $ref) => $this->presentReference($ref))->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** Active examinations in active categories, with search/category filters. */
    protected function publicExaminations(Request $request, ?ExaminationCategory $includeDescendantsOf = null)
    {
        return Examination::active()
            ->whereHas('category', fn ($q) => $q->active())
            ->with(['category', 'examOrganization' => fn ($q) => $q->active()])
            ->search($request->string('search')->toString(), ['name_en', 'name_ne', 'slug', 'code'])
            ->when($includeDescendantsOf, function ($query) use ($includeDescendantsOf) {
                $ids = [$includeDescendantsOf->id, ...$this->activeDescendantIds($includeDescendantsOf)];
                $query->whereIn('examination_category_id', $ids);
            })
            ->when(! $includeDescendantsOf && $request->filled('category'), function ($query) use ($request) {
                $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')));
            })
            ->orderBy('sort_order')->orderBy('name_en');
    }

    /** @return list<int> */
    protected function activeDescendantIds(ExaminationCategory $category): array
    {
        $ids = [];
        $queue = [$category->id];
        while ($queue) {
            $children = ExaminationCategory::active()
                ->whereIn('parent_id', $queue)->pluck('id')->all();
            $queue = array_values(array_diff($children, $ids));
            $ids = [...$ids, ...$queue];
        }

        return $ids;
    }

    /** Nested syllabus-item tree from a flat active collection. @return list<array<string, mixed>> */
    protected function itemTree($items): array
    {
        $byParent = $items->groupBy(fn (SyllabusItem $item) => $item->parent_id ?? 0);
        $build = function ($parentId) use (&$build, $byParent) {
            return $byParent->get($parentId, collect())
                ->sortBy([['sort_order', 'asc'], ['title_en', 'asc']])
                ->map(fn (SyllabusItem $item) => [
                    'title_en' => $item->title_en,
                    'title_ne' => $item->title_ne,
                    'description_en' => $item->description_en,
                    'marks' => $item->marks !== null ? (float) $item->marks : null,
                    'subject' => $item->subject?->name_en,
                    'topic' => $item->topic?->name_en,
                    'subtopic' => $item->subtopic?->name_en,
                    'children' => $build($item->id),
                ])->values()->all();
        };

        return $build(0);
    }

    /** @return array<string, mixed> */
    protected function presentExamination(Examination $exam): array
    {
        return [
            'name_en' => $exam->name_en,
            'name_ne' => $exam->name_ne,
            'slug' => $exam->slug,
            'code' => $exam->code,
            'mode' => $exam->mode,
            'category' => $exam->category ? [
                'name_en' => $exam->category->name_en,
                'name_ne' => $exam->category->name_ne,
                'slug' => $exam->category->slug,
            ] : null,
            'organization' => $exam->examOrganization ? [
                'name_en' => $exam->examOrganization->name_en,
                'name_ne' => $exam->examOrganization->name_ne,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    protected function presentReference(ExaminationReference $reference): array
    {
        return [
            'title_en' => $reference->title_en,
            'title_ne' => $reference->title_ne,
            'type' => $reference->type,
            'url' => $reference->url,
            'document_url' => $reference->document_url,
            'publisher' => $reference->publisher,
            'published_date' => $reference->published_date?->format('Y-m-d'),
            'description_en' => $reference->description_en,
        ];
    }
}
