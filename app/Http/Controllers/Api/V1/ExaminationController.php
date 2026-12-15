<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\StudentQueries;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Examination;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile Phase 4: examination directory (list/detail with published
 * syllabus versions grouped by subject/topic), subjects list.
 * Only active examinations and published syllabus data are exposed.
 */
class ExaminationController extends Controller
{
    use StudentQueries;

    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', $request->input('search', '')));

        $page = Examination::where('is_active', true)
            ->when($request->filled('category_id'),
                fn ($x) => $x->where('examination_category_id', (int) $request->input('category_id')))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w
                ->where('name_en', 'like', '%'.$q.'%')
                ->orWhere('name_ne', 'like', '%'.$q.'%')
                ->orWhere('slug', 'like', '%'.$q.'%')
                ->orWhere('description_en', 'like', '%'.$q.'%')))
            ->with(['category', 'examOrganization'])
            ->withCount([
                'tests as tests_count' => fn ($x) => $x->where('status', 'published')
                    ->whereNotNull('published_version_id')->where('visibility', 'platform'),
                'materials as materials_count' => fn ($x) => $x->publiclyVisible(),
                'courses as courses_count' => fn ($x) => $x->where('status', 'published'),
            ])
            ->orderBy('sort_order')->orderBy('name_en')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, fn (Examination $e) => $this->examinationRow($e));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $exam = Examination::where('slug', $slug)->where('is_active', true)
            ->with(['category', 'examOrganization', 'levels'])
            ->withCount([
                'tests as tests_count' => fn ($x) => $x->where('status', 'published')
                    ->whereNotNull('published_version_id')->where('visibility', 'platform'),
                'materials as materials_count' => fn ($x) => $x->publiclyVisible(),
                'courses as courses_count' => fn ($x) => $x->where('status', 'published'),
            ])
            ->first();
        if (! $exam) {
            return ApiPresenter::error('Examination not found.', 404);
        }

        $versions = SyllabusVersion::where('examination_id', $exam->id)
            ->where('status', 'published')->where('is_active', true)
            ->with([
                'examLevel:id,name_en,name_ne,slug',
                'subjects' => fn ($x) => $x->where('subjects.is_active', true),
                'items' => fn ($x) => $x->where('is_active', true)
                    ->with(['subject:id,name_en,name_ne,slug', 'topic:id,name_en,name_ne,slug,subject_id']),
            ])
            ->orderByDesc('is_current')->orderBy('sort_order')->orderByDesc('id')
            ->get();

        $data = $this->examinationRow($exam);
        $data['description_ne'] = $exam->description_ne;
        $data['mode'] = $exam->mode;
        $data['code'] = $exam->code;
        $data['levels'] = $exam->levels->map(fn ($l) => [
            'id' => $l->id, 'name' => $l->name_en, 'name_en' => $l->name_en,
            'name_ne' => $l->name_ne, 'slug' => $l->slug,
        ])->values()->all();
        $data['syllabus_versions'] = $versions->map(fn (SyllabusVersion $v) => $this->versionRow($v))->values()->all();
        // Flat subject union across published versions (current first).
        $data['subjects'] = collect($data['syllabus_versions'])
            ->flatMap(fn ($v) => $v['subjects'])
            ->unique('id')->values()->all();

        $data['tests'] = $this->visibleTests($user)
            ->where('examination_id', $exam->id)
            ->with(['category'])->withCount('testQuestions')
            ->latest('published_at')->latest('id')->limit(10)->get()
            ->map(fn ($t) => ApiPresenter::test($t, $user))->values()->all();

        $data['materials'] = StudyMaterial::publiclyVisible()
            ->where('examination_id', $exam->id)
            ->with(['resourceCategory'])
            ->latest('published_at')->latest('id')->limit(10)->get()
            ->map(fn (StudyMaterial $m) => ApiPresenter::material($m, $user))->values()->all();

        $courses = Course::where('status', 'published')->where('examination_id', $exam->id)
            ->with(['teacher:id,name', 'owner:id,name', 'category'])
            ->withCount(['publishedLessons as lessons_count'])
            ->withSum(['publishedLessons as duration_minutes'], 'duration_minutes')
            ->orderBy('sort_order')->latest('id')->limit(10)->get();
        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->whereIn('status', ['active', 'completed'])->get()->keyBy('course_id');
        $data['courses'] = $courses
            ->map(fn (Course $c) => ApiPresenter::course($c, $enrollments[$c->id] ?? null, $user))
            ->values()->all();

        return ApiPresenter::ok($data);
    }

    /** Active subjects; category_id filters via published syllabi of that category's examinations. */
    public function subjects(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', $request->input('search', '')));

        $page = Subject::where('is_active', true)
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w
                ->where('name_en', 'like', '%'.$q.'%')
                ->orWhere('name_ne', 'like', '%'.$q.'%')
                ->orWhere('slug', 'like', '%'.$q.'%')
                ->orWhere('code', 'like', '%'.$q.'%')))
            ->when($request->filled('category_id'), fn ($x) => $x->whereHas(
                'syllabusVersions',
                fn ($v) => $v->where('syllabus_versions.status', 'published')
                    ->whereHas('examination', fn ($e) => $e
                        ->where('examination_category_id', (int) $request->input('category_id'))
                        ->where('is_active', true))))
            ->when($request->filled('examination_id'), fn ($x) => $x->whereHas(
                'syllabusVersions',
                fn ($v) => $v->where('syllabus_versions.status', 'published')
                    ->where('syllabus_versions.examination_id', (int) $request->input('examination_id'))))
            ->withCount(['topics as topics_count' => fn ($x) => $x->where('is_active', true)])
            ->orderBy('sort_order')->orderBy('name_en')
            ->paginate(ApiPresenter::perPage($request->input('per_page')));

        return ApiPresenter::paginated($page, fn (Subject $s) => [
            'id' => $s->id,
            'name' => $s->name_en,
            'name_en' => $s->name_en,
            'name_ne' => $s->name_ne,
            'slug' => $s->slug,
            'code' => $s->code,
            'description' => $s->description_en,
            'description_en' => $s->description_en,
            'description_ne' => $s->description_ne,
            'topics_count' => (int) $s->topics_count,
        ]);
    }

    private function examinationRow(Examination $e): array
    {
        $tests = (int) ($e->tests_count ?? 0);
        $materials = (int) ($e->materials_count ?? 0);
        $courses = (int) ($e->courses_count ?? 0);

        return [
            'id' => $e->id,
            'slug' => $e->slug,
            'title' => $e->name_en,
            'title_en' => $e->name_en,
            'title_ne' => $e->name_ne,
            'name' => $e->name_en,
            'name_en' => $e->name_en,
            'name_ne' => $e->name_ne,
            'category' => ApiPresenter::category($e->category),
            'organization' => $e->examOrganization ? [
                'id' => $e->examOrganization->id,
                'name' => $e->examOrganization->name_en,
                'name_en' => $e->examOrganization->name_en,
                'name_ne' => $e->examOrganization->name_ne,
                'slug' => $e->examOrganization->slug,
            ] : null,
            'description' => $e->description_en,
            'description_en' => $e->description_en,
            // Total related learning resources (tests + materials + courses).
            'resources_count' => $tests + $materials + $courses,
            'tests_count' => $tests,
            'materials_count' => $materials,
            'courses_count' => $courses,
        ];
    }

    private function versionRow(SyllabusVersion $v): array
    {
        $itemsBySubject = $v->items->groupBy(fn ($i) => $i->subject_id ?? 0);

        $subjects = $v->subjects->map(function (Subject $s) use ($itemsBySubject) {
            $items = $itemsBySubject->get($s->id, collect());

            return [
                'id' => $s->id,
                'name' => $s->name_en,
                'name_en' => $s->name_en,
                'name_ne' => $s->name_ne,
                'slug' => $s->slug,
                'code' => $s->code,
                'full_marks' => $s->pivot->full_marks !== null ? (float) $s->pivot->full_marks : null,
                'pass_marks' => $s->pivot->pass_marks !== null ? (float) $s->pivot->pass_marks : null,
                'weightage' => $s->pivot->weightage !== null ? (float) $s->pivot->weightage : null,
                'topics' => $this->topicGroups($items),
                'items' => $items->map(fn ($i) => $this->itemRow($i))->values()->all(),
            ];
        })->values();

        // Items whose subject is not attached to the version still show,
        // grouped under their own subject (or a null-subject group).
        $attached = $v->subjects->pluck('id')->all();
        foreach ($itemsBySubject as $subjectId => $items) {
            if ($subjectId && in_array($subjectId, $attached, true)) {
                continue;
            }
            $subject = $items->first()?->subject;
            $subjects->push([
                'id' => $subject?->id,
                'name' => $subject?->name_en,
                'name_en' => $subject?->name_en,
                'name_ne' => $subject?->name_ne,
                'slug' => $subject?->slug,
                'code' => null,
                'full_marks' => null, 'pass_marks' => null, 'weightage' => null,
                'topics' => $this->topicGroups($items),
                'items' => $items->map(fn ($i) => $this->itemRow($i))->values()->all(),
            ]);
        }

        return [
            'id' => $v->id,
            'title' => $v->title_en,
            'title_en' => $v->title_en,
            'title_ne' => $v->title_ne,
            'version_label' => $v->version_label,
            'is_current' => (bool) $v->is_current,
            'status' => $v->status,
            'effective_from_bs' => $v->effective_from_bs,
            'effective_from_ad' => $v->effective_from_ad?->format('Y-m-d'),
            'description' => $v->description_en,
            'description_en' => $v->description_en,
            'description_ne' => $v->description_ne,
            'level' => $v->examLevel ? [
                'id' => $v->examLevel->id, 'name_en' => $v->examLevel->name_en,
                'name_ne' => $v->examLevel->name_ne, 'slug' => $v->examLevel->slug,
            ] : null,
            'subjects' => $subjects->values()->all(),
        ];
    }

    private function topicGroups($items): array
    {
        return $items->groupBy(fn ($i) => $i->topic_id ?? 0)
            ->map(function ($group) {
                $topic = $group->first()?->topic;

                return [
                    'id' => $topic?->id,
                    'name' => $topic?->name_en,
                    'name_en' => $topic?->name_en,
                    'name_ne' => $topic?->name_ne,
                    'slug' => $topic?->slug,
                    'items' => $group->map(fn ($i) => $this->itemRow($i))->values()->all(),
                ];
            })->values()->all();
    }

    private function itemRow($i): array
    {
        return [
            'id' => $i->id,
            'title' => $i->title_en,
            'title_en' => $i->title_en,
            'title_ne' => $i->title_ne,
            'description' => $i->description_en,
            'description_en' => $i->description_en,
            'description_ne' => $i->description_ne,
            'marks' => $i->marks !== null ? (float) $i->marks : null,
            'subject_id' => $i->subject_id,
            'topic_id' => $i->topic_id,
            'subtopic_id' => $i->subtopic_id,
            'parent_id' => $i->parent_id,
            'sort_order' => (int) $i->sort_order,
        ];
    }
}
