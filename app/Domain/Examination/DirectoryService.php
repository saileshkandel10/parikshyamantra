<?php

namespace App\Domain\Examination;

use App\Models\ExamLevel;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\Subject;
use App\Models\Subtopic;
use App\Models\SyllabusVersion;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

/**
 * Cross-field rules and write-side invariants for the examination
 * directory that plain field rules cannot express: tree cycle prevention,
 * parent/child chain consistency, single current syllabus version,
 * reference URL-or-document requirement and force-delete child guards.
 */
class DirectoryService
{
    /**
     * Add cross-field validation errors for a directory write.
     *
     * @param  array<string, mixed>  $data  validated input
     * @param  Model|null  $record  existing record on update
     */
    public function validateCrossFields(string $module, array $data, ?Model $record, Validator $validator, bool $hasDocumentUpload = false): void
    {
        match ($module) {
            'categories' => $this->validateTreeParent(
                ExaminationCategory::class, $data['parent_id'] ?? null, $record, $validator, 'parent_id', 'category'),
            'syllabus-items' => $this->validateSyllabusItem($data, $record, $validator),
            'syllabus-versions' => $this->validateSyllabusVersion($data, $record, $validator),
            'references' => $this->validateReference($data, $record, $validator, $hasDocumentUpload),
            default => null,
        };
    }

    /** A tree node cannot be its own parent or descend from itself. */
    private function validateTreeParent(string $modelClass, mixed $parentId, ?Model $record, Validator $validator, string $field, string $noun): void
    {
        if (! $parentId) {
            return;
        }

        if ($record && (int) $parentId === $record->id) {
            $validator->errors()->add($field, "A {$noun} cannot be its own parent.");

            return;
        }

        if ($record) {
            // Walk up from the proposed parent; reaching the record = cycle.
            $seen = [];
            $nodeId = (int) $parentId;
            while ($nodeId && ! in_array($nodeId, $seen, true)) {
                if ($nodeId === $record->id) {
                    $validator->errors()->add($field, "This parent would create a cycle in the {$noun} tree.");

                    return;
                }
                $seen[] = $nodeId;
                $nodeId = $modelClass::withTrashed()->whereKey($nodeId)->value('parent_id');
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function validateSyllabusItem(array $data, ?Model $record, Validator $validator): void
    {
        $this->validateTreeParent(\App\Models\SyllabusItem::class, $data['parent_id'] ?? null, $record, $validator, 'parent_id', 'syllabus item');

        if (! empty($data['parent_id'])) {
            $parent = \App\Models\SyllabusItem::withTrashed()->find($data['parent_id']);
            if ($parent && (int) $parent->syllabus_version_id !== (int) ($data['syllabus_version_id'] ?? 0)) {
                $validator->errors()->add('parent_id', 'The parent item must belong to the same syllabus version.');
            }
        }

        if (! empty($data['topic_id'])) {
            $topic = Topic::withTrashed()->find($data['topic_id']);
            if ($topic && ! empty($data['subject_id']) && (int) $topic->subject_id !== (int) $data['subject_id']) {
                $validator->errors()->add('topic_id', 'The selected topic does not belong to the selected subject.');
            }
            if ($topic && empty($data['subject_id'])) {
                $validator->errors()->add('subject_id', 'Select the subject that the topic belongs to.');
            }
        }

        if (! empty($data['subtopic_id'])) {
            $subtopic = Subtopic::withTrashed()->find($data['subtopic_id']);
            if ($subtopic && (empty($data['topic_id']) || (int) $subtopic->topic_id !== (int) $data['topic_id'])) {
                $validator->errors()->add('subtopic_id', 'The selected subtopic does not belong to the selected topic.');
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function validateSyllabusVersion(array $data, ?Model $record, Validator $validator): void
    {
        if (! empty($data['exam_level_id'])) {
            $level = ExamLevel::withTrashed()->find($data['exam_level_id']);
            if ($level && (int) $level->examination_id !== (int) ($data['examination_id'] ?? 0)) {
                $validator->errors()->add('exam_level_id', 'The selected level/position does not belong to the selected examination.');
            }
        }

        // Version label unique per examination + level, including NULL level
        // (the DB unique index cannot enforce the NULL case on MySQL).
        $duplicate = SyllabusVersion::withTrashed()
            ->where('examination_id', $data['examination_id'] ?? 0)
            ->when(! empty($data['exam_level_id']),
                fn ($q) => $q->where('exam_level_id', $data['exam_level_id']),
                fn ($q) => $q->whereNull('exam_level_id'))
            ->where('version_label', $data['version_label'] ?? '')
            ->when($record, fn ($q) => $q->whereKeyNot($record->id))
            ->exists();

        if ($duplicate) {
            $validator->errors()->add('version_label', 'This version label already exists for the examination and level.');
        }
    }

    /** @param array<string, mixed> $data */
    private function validateReference(array $data, ?Model $record, Validator $validator, bool $hasDocumentUpload): void
    {
        $targetClass = match ($data['referenceable_type'] ?? null) {
            'examination' => Examination::class,
            'syllabus_version' => SyllabusVersion::class,
            'subject' => Subject::class,
            default => null,
        };

        if ($targetClass && ! empty($data['referenceable_id'])
            && ! $targetClass::withTrashed()->whereKey($data['referenceable_id'])->exists()) {
            $validator->errors()->add('referenceable_id', 'The selected record does not exist for the chosen type.');
        }

        $hasUrl = ! empty($data['url']);
        $hasExistingDocument = $record && ! empty($record->document_path) && empty($data['remove_document']);
        if (! $hasUrl && ! $hasDocumentUpload && ! $hasExistingDocument) {
            $validator->errors()->add('url', 'Provide a URL and/or upload a document.');
        }
    }

    /**
     * Enforce syllabus-version invariants after save: single is_current per
     * examination+level, published_at stamped when first published.
     */
    public function afterSyllabusVersionSaved(SyllabusVersion $version): void
    {
        DB::transaction(function () use ($version) {
            if ($version->is_current) {
                SyllabusVersion::withTrashed()
                    ->where('examination_id', $version->examination_id)
                    ->when($version->exam_level_id,
                        fn ($q) => $q->where('exam_level_id', $version->exam_level_id),
                        fn ($q) => $q->whereNull('exam_level_id'))
                    ->whereKeyNot($version->id)
                    ->update(['is_current' => false]);
            }

            if ($version->status === 'published' && ! $version->published_at) {
                $version->forceFill(['published_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Total child records (including trashed) that block force deletion
     * and are warned about on soft deletion.
     */
    public function childCount(string $module, Model $record): int
    {
        $spec = DirectoryModules::get($module);
        $total = 0;

        foreach ($spec['children'] as $relation) {
            $query = $record->{$relation}();
            $related = $query->getRelated();
            if (method_exists($related, 'bootSoftDeletes') || in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($related), true)) {
                $query->withTrashed();
            }
            $total += $query->count();
        }

        return $total;
    }

    /**
     * Select options for a model field: [{value, label}], tree fields
     * indented by depth. Trashed records are excluded.
     *
     * @return list<array{value: int, label: string}>
     */
    public function modelOptions(string $modelClass, bool $hierarchy = false): array
    {
        $titleField = in_array('name_en', (new $modelClass)->getFillable(), true) ? 'name_en' : 'title_en';
        $records = $modelClass::query()
            ->orderBy('sort_order')->orderBy($titleField)
            ->get(['id', $titleField, ...($hierarchy ? ['parent_id'] : [])]);

        if (! $hierarchy) {
            return $records->map(fn ($r) => ['value' => $r->id, 'label' => $r->{$titleField}])->values()->all();
        }

        // Depth-first ordering with indentation for tree selects.
        $byParent = $records->groupBy(fn ($r) => $r->parent_id ?? 0);
        $options = [];
        $walk = function ($parentId, int $depth) use (&$walk, $byParent, $titleField, &$options) {
            foreach ($byParent->get($parentId, collect()) as $record) {
                $options[] = ['value' => $record->id, 'label' => str_repeat('— ', $depth).$record->{$titleField}];
                $walk($record->id, $depth + 1);
            }
        };
        $walk(0, 0);
        // Orphans whose parent is trashed/missing still need to be selectable.
        $seen = array_column($options, 'value');
        foreach ($records as $record) {
            if (! in_array($record->id, $seen, true)) {
                $options[] = ['value' => $record->id, 'label' => $record->{$titleField}];
            }
        }

        return $options;
    }

    /** Descendant ids of a tree record (for excluding from parent selects). @return list<int> */
    public function descendantIds(string $modelClass, int $id): array
    {
        $ids = [];
        $queue = [$id];
        while ($queue) {
            $current = array_pop($queue);
            $children = $modelClass::withTrashed()->where('parent_id', $current)->pluck('id')->all();
            foreach ($children as $child) {
                if (! in_array($child, $ids, true)) {
                    $ids[] = $child;
                    $queue[] = $child;
                }
            }
        }

        return $ids;
    }
}
