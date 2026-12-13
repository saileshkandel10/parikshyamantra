<?php

namespace App\Http\Controllers\Admin\Directory;

use App\Domain\Examination\DirectoryModules;
use App\Domain\Examination\DirectoryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Directory\DirectoryRequest;
use App\Models\Examination;
use App\Models\Subject;
use App\Models\SyllabusVersion;
use App\Policies\DirectoryPolicy;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared admin CRUD for the 10 examination-directory modules.
 * Concrete controllers only declare their module key and Form Request;
 * behaviour (search/filter/pagination, soft delete/restore, Super-Admin
 * force delete with child guard, bulk actions, status toggle, audit
 * logging) lives here once. Authorization via DirectoryPolicy.
 */
abstract class DirectoryController extends Controller
{
    abstract protected function module(): string;

    public function __construct(
        protected DirectoryService $service,
        protected AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    protected function spec(): array
    {
        return DirectoryModules::get($this->module());
    }

    protected function modelClass(): string
    {
        return $this->spec()['model'];
    }

    protected function findRecord(int $id): Model
    {
        return $this->modelClass()::withTrashed()->findOrFail($id);
    }

    // ---- index --------------------------------------------------------------

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', [$this->modelClass(), $this->module()]);
        $spec = $this->spec();

        $query = $this->modelClass()::query()->with($spec['eager']);
        foreach ($spec['children'] as $relation) {
            $query->withCount([$relation.' as count_'.$relation => fn ($q) => $this->countWithTrashed($q)]);
        }

        $status = $request->string('status')->toString();
        if ($status === 'trashed') {
            $query->onlyTrashed();
        } elseif ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $query->search($request->string('search')->toString(), $spec['search']);

        foreach ($spec['fields'] as $field) {
            if (empty($field['filter'])) {
                continue;
            }
            $param = $field['filter_param'] ?? $field['name'];
            if ($request->filled($param)) {
                $query->where($field['name'], $request->input($param));
            }
        }

        $sortable = [$spec['title_field'], 'sort_order', 'created_at'];
        $sort = in_array($request->string('sort')->toString(), $sortable, true)
            ? $request->string('sort')->toString() : 'sort_order';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sort, $direction)->orderBy($spec['title_field']);

        $items = $query->paginate(15)->withQueryString()
            ->through(fn (Model $record) => $this->presentRow($record));

        return Inertia::render('Admin/Directory/Index', [
            'module' => $this->modulePayload(),
            'items' => $items,
            'columns' => $spec['columns'],
            'filters' => $request->only(['search', 'status', 'sort', 'direction',
                ...collect($spec['fields'])->filter(fn ($f) => ! empty($f['filter']))
                    ->map(fn ($f) => $f['filter_param'] ?? $f['name'])->all()]),
            'filterFields' => $this->filterFields(),
            'abilities' => $this->abilities($request),
        ]);
    }

    // ---- create / store -------------------------------------------------------

    public function create(Request $request): Response
    {
        $this->authorize('create', [$this->modelClass(), $this->module()]);

        return Inertia::render('Admin/Directory/Form', [
            'module' => $this->modulePayload(),
            'fields' => $this->formFields(),
            'record' => null,
            'defaults' => $this->defaults(),
            'targetOptions' => $this->targetOptions(),
        ]);
    }

    protected function storeRecord(DirectoryRequest $request): RedirectResponse
    {
        $this->authorize('create', [$this->modelClass(), $this->module()]);

        $data = $request->directoryData();
        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;

        $record = DB::transaction(function () use ($request, $data) {
            if ($this->module() === 'references' && $request->hasFile('document')) {
                $data['document_path'] = $request->file('document')->store('references', 'public');
            }
            $record = $this->modelClass()::create($data);
            $this->afterSave($record);

            return $record;
        });

        $this->audit->log("directory.{$this->module()}.created", $request->user(), $record, null,
            $this->auditableValues($record));

        return redirect()->route("admin.{$this->module()}.show", $record->id)
            ->with('success', $this->spec()['singular'].' created.');
    }

    // ---- show -----------------------------------------------------------------

    public function show(Request $request, int $id): Response
    {
        $record = $this->findRecord($id);
        $this->authorize('view', [$record, $this->module()]);
        $record->load($this->spec()['eager']);

        return Inertia::render('Admin/Directory/Show', [
            'module' => $this->modulePayload(),
            'record' => $this->presentDetail($record),
            'details' => $this->detailFields($record),
            'sections' => $this->showSections($record),
            'syllabusSubjects' => $this->module() === 'syllabus-versions'
                ? $this->syllabusSubjectsPayload($record) : null,
            'abilities' => $this->abilities($request),
        ]);
    }

    // ---- edit / update ----------------------------------------------------------

    public function edit(Request $request, int $id): Response
    {
        $record = $this->findRecord($id);
        $this->authorize('update', [$record, $this->module()]);

        return Inertia::render('Admin/Directory/Form', [
            'module' => $this->modulePayload(),
            'fields' => $this->formFields($record),
            'record' => $this->presentDetail($record),
            'defaults' => $this->defaults(),
            'targetOptions' => $this->targetOptions(),
        ]);
    }

    protected function updateRecord(DirectoryRequest $request, int $id): RedirectResponse
    {
        $record = $this->findRecord($id);
        $this->authorize('update', [$record, $this->module()]);

        $old = $this->auditableValues($record);
        $data = $request->directoryData();
        $data['updated_by'] = $request->user()->id;

        DB::transaction(function () use ($request, $record, $data) {
            if ($this->module() === 'references') {
                if ($request->hasFile('document')) {
                    if ($record->document_path) {
                        Storage::disk('public')->delete($record->document_path);
                    }
                    $data['document_path'] = $request->file('document')->store('references', 'public');
                } elseif ($request->boolean('remove_document') && $record->document_path) {
                    Storage::disk('public')->delete($record->document_path);
                    $data['document_path'] = null;
                }
            }
            $record->fill($data)->save();
            $this->afterSave($record);
        });

        $this->audit->log("directory.{$this->module()}.updated", $request->user(), $record,
            $old, $this->auditableValues($record->fresh()));

        return redirect()->route("admin.{$this->module()}.show", $record->id)
            ->with('success', $this->spec()['singular'].' updated.');
    }

    // ---- delete / restore / force delete / toggle / bulk ------------------------

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $record = $this->findRecord($id);
        $this->authorize('delete', [$record, $this->module()]);
        abort_if($record->trashed(), 404);

        $childCount = $this->service->childCount($this->module(), $record);
        $record->delete();

        $this->audit->log("directory.{$this->module()}.deleted", $request->user(), $record,
            ['deleted_at' => null], ['deleted_at' => $record->deleted_at?->toIso8601String(), 'child_count' => $childCount]);

        $message = $this->spec()['singular'].' moved to trash.';
        if ($childCount > 0) {
            $message .= " Warning: it still has {$childCount} related record(s), which are now hidden from the public directory where applicable.";
        }

        return back()->with('success', $message);
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $record = $this->findRecord($id);
        $this->authorize('restore', [$record, $this->module()]);
        abort_unless($record->trashed(), 404);

        $record->restore();
        $this->audit->log("directory.{$this->module()}.restored", $request->user(), $record,
            ['deleted_at' => 'trashed'], ['deleted_at' => null]);

        return back()->with('success', $this->spec()['singular'].' restored.');
    }

    public function forceDestroy(Request $request, int $id): RedirectResponse
    {
        $record = $this->findRecord($id);
        // Force deletion is Super-Admin-only, checked explicitly because
        // Gate::before would bypass a policy for Super Admins anyway and
        // Admins hold directory.delete.
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super Admin may permanently delete directory records.');

        $childCount = $this->service->childCount($this->module(), $record);
        if ($childCount > 0) {
            return back()->with('error',
                "Cannot permanently delete: {$childCount} related record(s) still reference this {$this->spec()['singular']}. Delete or reassign them first.");
        }

        $values = $this->auditableValues($record);
        if ($this->module() === 'references' && $record->document_path) {
            Storage::disk('public')->delete($record->document_path);
        }
        $record->forceDelete();

        $this->audit->log("directory.{$this->module()}.force-deleted", $request->user(), null, $values, null);

        return redirect()->route("admin.{$this->module()}.index")
            ->with('success', $this->spec()['singular'].' permanently deleted.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $record = $this->findRecord($id);
        $this->authorize('update', [$record, $this->module()]);

        $record->forceFill([
            'is_active' => ! $record->is_active,
            'updated_by' => $request->user()->id,
        ])->save();

        $this->audit->log("directory.{$this->module()}.status-changed", $request->user(), $record,
            ['is_active' => ! $record->is_active], ['is_active' => $record->is_active]);

        return back()->with('success', $this->spec()['singular'].' '.($record->is_active ? 'activated.' : 'deactivated.'));
    }

    /** Syllabus versions only: publish + mark current in one action. */
    public function publish(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->module() === 'syllabus-versions', 404);
        /** @var SyllabusVersion $record */
        $record = $this->findRecord($id);
        $this->authorize('update', [$record, $this->module()]);

        DB::transaction(function () use ($request, $record) {
            $record->forceFill([
                'status' => 'published',
                'is_current' => true,
                'is_active' => true,
                'published_at' => $record->published_at ?? now(),
                'updated_by' => $request->user()->id,
            ])->save();
            $this->service->afterSyllabusVersionSaved($record);
        });

        $this->audit->log('directory.syllabus-versions.published', $request->user(), $record,
            null, ['status' => 'published', 'is_current' => true]);

        return back()->with('success', 'Syllabus version published and set as current.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:activate,deactivate,delete,restore'],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $this->authorize('bulk', [$this->modelClass(), $this->module(), $validated['action']]);

        $records = $this->modelClass()::withTrashed()->whereIn('id', $validated['ids'])->get();
        $affected = 0;

        DB::transaction(function () use ($request, $records, $validated, &$affected) {
            foreach ($records as $record) {
                $changed = match ($validated['action']) {
                    'activate' => ! $record->trashed() && ! $record->is_active
                        ? (bool) $record->forceFill(['is_active' => true, 'updated_by' => $request->user()->id])->save() : false,
                    'deactivate' => ! $record->trashed() && $record->is_active
                        ? (bool) $record->forceFill(['is_active' => false, 'updated_by' => $request->user()->id])->save() : false,
                    'delete' => ! $record->trashed() ? (bool) $record->delete() : false,
                    'restore' => $record->trashed() ? (bool) $record->restore() : false,
                };
                $affected += $changed ? 1 : 0;
            }
        });

        $this->audit->log("directory.{$this->module()}.bulk-{$validated['action']}", $request->user(), null,
            null, ['ids' => $validated['ids'], 'affected' => $affected]);

        return back()->with('success', "Bulk {$validated['action']} applied to {$affected} record(s).");
    }

    // ---- helpers ------------------------------------------------------------------

    protected function afterSave(Model $record): void
    {
        if ($record instanceof SyllabusVersion) {
            $this->service->afterSyllabusVersionSaved($record);
        }
    }

    protected function countWithTrashed($query): void
    {
        // withCount callbacks receive the relation's Eloquent builder.
        $related = method_exists($query, 'getRelated') ? $query->getRelated() : $query->getModel();
        if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($related), true)) {
            $query->withTrashed();
        }
    }

    /** @return array<string, mixed> */
    protected function modulePayload(): array
    {
        $spec = $this->spec();

        return [
            'key' => $this->module(),
            'label' => $spec['label'],
            'singular' => $spec['singular'],
            'title_field' => $spec['title_field'],
        ];
    }

    /** @return array<string, bool> */
    protected function abilities(Request $request): array
    {
        $policy = app(DirectoryPolicy::class);
        $user = $request->user();

        return [
            'manage' => $user->isSuperAdmin() || $policy->canManage($user, $this->module()),
            'delete' => $user->isSuperAdmin() || $policy->canDelete($user, $this->module()),
            'forceDelete' => $user->isSuperAdmin(),
        ];
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        $defaults = [];
        foreach ($this->spec()['fields'] as $field) {
            $defaults[$field['name']] = match (true) {
                $field['name'] === 'is_active' => true,
                $field['type'] === 'checkbox' => false,
                $field['name'] === 'sort_order' => 0,
                $field['name'] === 'status' => 'draft',
                $field['name'] === 'type' && $this->module() === 'exam-levels' => 'level',
                $field['name'] === 'type' && $this->module() === 'exam-organizations' => 'government',
                $field['name'] === 'type' && $this->module() === 'references' => 'website',
                $field['name'] === 'referenceable_type' => 'examination',
                default => '',
            };
        }

        return $defaults;
    }

    /**
     * Form field payloads with select options resolved. On edit, tree
     * parent selects exclude the record itself and its descendants.
     *
     * @return list<array<string, mixed>>
     */
    protected function formFields(?Model $record = null): array
    {
        $fields = [];
        foreach ($this->spec()['fields'] as $field) {
            $payload = collect($field)->except(['model', 'unique', 'unique_scope'])->all();
            if (! empty($field['options'])) {
                $payload['options'] = collect($field['options'])
                    ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
            } elseif (! empty($field['model'])) {
                $options = $this->service->modelOptions($field['model'], ! empty($field['hierarchy']));
                if ($record && $field['name'] === 'parent_id') {
                    $exclude = [$record->id, ...$this->service->descendantIds($field['model'], $record->id)];
                    $options = array_values(array_filter($options, fn ($o) => ! in_array($o['value'], $exclude, true)));
                }
                $payload['options'] = $options;
            }
            $fields[] = $payload;
        }

        return $fields;
    }

    /** @return list<array<string, mixed>> */
    protected function filterFields(): array
    {
        return collect($this->formFields())
            ->filter(fn ($field) => ! empty($field['filter']))
            ->map(fn ($field) => [
                'name' => $field['filter_param'] ?? $field['name'],
                'label' => $field['label'],
                'options' => $field['options'] ?? [],
            ])->values()->all();
    }

    /** Reference target options grouped by morph type. @return array<string, mixed>|null */
    protected function targetOptions(): ?array
    {
        if ($this->module() !== 'references') {
            return null;
        }

        return [
            'examination' => $this->service->modelOptions(Examination::class),
            'syllabus_version' => $this->service->modelOptions(SyllabusVersion::class),
            'subject' => $this->service->modelOptions(Subject::class),
        ];
    }

    /** @return array<string, mixed> */
    protected function presentRow(Model $record): array
    {
        $spec = $this->spec();
        $meta = [];
        foreach ($spec['columns'] as $column) {
            $meta[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                'value' => $this->columnValue($record, $column),
                'badge' => $column['badge'] ?? false,
            ];
        }

        $childCount = 0;
        foreach ($spec['children'] as $relation) {
            $childCount += (int) ($record->{'count_'.$relation} ?? 0);
        }

        return [
            'id' => $record->id,
            'title_en' => $record->displayNameEn(),
            'title_ne' => $record->displayNameNe(),
            'slug' => $record->slug ?? null,
            'is_active' => (bool) $record->is_active,
            'deleted_at' => $record->deleted_at?->toIso8601String(),
            'child_count' => $childCount,
            'meta' => $meta,
        ];
    }

    /** @param array<string, mixed> $column */
    protected function columnValue(Model $record, array $column): ?string
    {
        if (! empty($column['relation'])) {
            $related = $record;
            foreach (explode('.', $column['relation']) as $segment) {
                $related = $related?->{$segment};
                if (! $related) {
                    return null;
                }
            }
            if ($column['field'] === 'display') {
                return $related instanceof Model ? $related->displayNameEn() : null;
            }

            return $related->{$column['field']} !== null ? (string) $related->{$column['field']} : null;
        }

        $value = $record->{$column['field']} ?? null;
        if (! empty($column['boolean'])) {
            return $value ? 'Yes' : 'No';
        }

        return $value !== null && $value !== '' ? (string) $value : null;
    }

    /** @return array<string, mixed> */
    protected function presentDetail(Model $record): array
    {
        $values = [];
        foreach ($this->spec()['fields'] as $field) {
            if ($field['type'] === 'file') {
                continue;
            }
            $value = $record->{$field['name']} ?? null;
            $values[$field['name']] = $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d') : $value;
        }

        return [
            'id' => $record->id,
            'title_en' => $record->displayNameEn(),
            'title_ne' => $record->displayNameNe(),
            'is_active' => (bool) $record->is_active,
            'deleted_at' => $record->deleted_at?->toIso8601String(),
            'created_at' => $record->created_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
            'document_url' => $record->document_url ?? null,
            'values' => $values,
        ];
    }

    /** Label/value pairs for the show page. @return list<array<string, mixed>> */
    protected function detailFields(Model $record): array
    {
        $details = [];
        foreach ($this->formFields($record) as $field) {
            if ($field['type'] === 'file') {
                $details[] = ['label' => 'Document', 'value' => $record->document_url ?? null, 'url' => $record->document_url ?? null];
                continue;
            }
            $value = $record->{$field['name']} ?? null;
            if ($field['type'] === 'select' && ! empty($field['options'])) {
                $match = collect($field['options'])->firstWhere('value', $value);
                $value = $match['label'] ?? $value;
            } elseif ($field['type'] === 'checkbox') {
                $value = $value ? 'Yes' : 'No';
            } elseif ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d');
            }
            $details[] = ['label' => $field['label'], 'value' => $value !== null && $value !== '' ? (string) $value : null];
        }

        return $details;
    }

    /**
     * Related-record sections for show pages.
     *
     * @return list<array{label: string, module: string|null, items: list<array<string, mixed>>}>
     */
    protected function showSections(Model $record): array
    {
        $map = [
            'categories' => [['Child categories', 'children', 'categories'], ['Examinations', 'examinations', 'examinations']],
            'exam-organizations' => [['Examinations', 'examinations', 'examinations']],
            'examinations' => [['Levels & positions', 'levels', 'exam-levels'], ['Syllabus versions', 'syllabusVersions', 'syllabus-versions'], ['References', 'references', 'references']],
            'exam-levels' => [['Syllabus versions', 'syllabusVersions', 'syllabus-versions']],
            'syllabus-versions' => [['Syllabus items', 'items', 'syllabus-items'], ['References', 'references', 'references']],
            'subjects' => [['Topics', 'topics', 'topics'], ['Syllabus versions', 'syllabusVersions', 'syllabus-versions'], ['References', 'references', 'references']],
            'topics' => [['Subtopics', 'subtopics', 'subtopics']],
            'subtopics' => [['Syllabus items', 'syllabusItems', 'syllabus-items']],
            'syllabus-items' => [['Child items', 'children', 'syllabus-items']],
            'references' => [],
        ];

        $sections = [];
        foreach ($map[$this->module()] ?? [] as [$label, $relation, $module]) {
            $related = $record->{$relation}()->withTrashed()->limit(50)->get();
            $sections[] = [
                'label' => $label,
                'module' => $module,
                'items' => $related->map(fn (Model $item) => [
                    'id' => $item->id,
                    'title_en' => $item->displayNameEn(),
                    'title_ne' => $item->displayNameNe(),
                    'is_active' => (bool) $item->is_active,
                    'deleted' => $item->trashed(),
                    'href' => route("admin.{$module}.show", $item->id),
                ])->values()->all(),
            ];
        }

        return $sections;
    }

    /** Syllabus version subject attachments + attachable subjects. @return array<string, mixed> */
    protected function syllabusSubjectsPayload(SyllabusVersion $version): array
    {
        $attached = $version->subjects()->withTrashed()->get();

        return [
            'attached' => $attached->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'name_en' => $subject->name_en,
                'name_ne' => $subject->name_ne,
                'is_active' => (bool) $subject->is_active,
                'deleted' => $subject->trashed(),
                'full_marks' => $subject->pivot->full_marks !== null ? (float) $subject->pivot->full_marks : null,
                'pass_marks' => $subject->pivot->pass_marks !== null ? (float) $subject->pivot->pass_marks : null,
                'weightage' => $subject->pivot->weightage !== null ? (float) $subject->pivot->weightage : null,
                'sort_order' => (int) $subject->pivot->sort_order,
            ])->values()->all(),
            'available' => Subject::query()
                ->whereNotIn('id', $attached->pluck('id'))
                ->orderBy('name_en')
                ->get(['id', 'name_en'])
                ->map(fn (Subject $s) => ['value' => $s->id, 'label' => $s->name_en])
                ->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function auditableValues(Model $record): array
    {
        return collect($record->getAttributes())
            ->except(['created_at', 'updated_at', 'deleted_at'])
            ->all();
    }
}
