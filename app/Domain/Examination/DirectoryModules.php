<?php

namespace App\Domain\Examination;

use App\Models\ExamLevel;
use App\Models\ExamOrganization;
use App\Models\Examination;
use App\Models\ExaminationCategory;
use App\Models\ExaminationReference;
use App\Models\Subject;
use App\Models\Subtopic;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\Topic;

/**
 * Registry of the 10 examination-directory modules (Phase 3).
 *
 * One declarative spec per module drives: admin index columns/filters,
 * create/edit form fields (rendered by shared Vue components), Form
 * Request validation rules, search columns and force-delete child guards.
 * Adding a field is a one-line change here plus the migration/fillable.
 *
 * Field spec keys: name, label, type (text|textarea|select|number|
 * checkbox|date|file), required, nullable, max, options (static
 * value=>label), model (select options from a model), hierarchy (indent
 * tree options), filter (show in index filter bar), slug, unique,
 * unique_scope (columns scoping slug/code uniqueness), step, hint.
 */
final class DirectoryModules
{
    /** Modules a Content Editor may manage via `content.manage`. */
    public const CONTENT_MODULES = ['subjects', 'topics', 'subtopics', 'syllabus-items', 'references'];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'categories' => [
                'model' => ExaminationCategory::class,
                'label' => 'Examination Categories',
                'singular' => 'Category',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug'],
                'eager' => ['parent'],
                'children' => ['children', 'examinations'],
                'columns' => [
                    ['key' => 'parent', 'label' => 'Parent', 'relation' => 'parent', 'field' => 'name_en'],
                    ['key' => 'slug', 'label' => 'Slug', 'field' => 'slug'],
                    ['key' => 'sort_order', 'label' => 'Order', 'field' => 'sort_order'],
                ],
                'fields' => [
                    self::select('parent_id', 'Parent category', ExaminationCategory::class, nullable: true, hierarchy: true, filter: true),
                    ...self::bilingualName(),
                    self::slug(),
                    ...self::bilingualDescription(),
                    self::text('icon', 'Icon key', nullable: true, max: 60, hint: 'Optional icon identifier, e.g. landmark, bank, shield.'),
                    ...self::orderAndActive(),
                ],
            ],
            'exam-organizations' => [
                'model' => ExamOrganization::class,
                'label' => 'Exam Organizations',
                'singular' => 'Exam Organization',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug', 'email'],
                'eager' => [],
                'children' => ['examinations'],
                'columns' => [
                    ['key' => 'type', 'label' => 'Type', 'field' => 'type', 'badge' => true],
                    ['key' => 'slug', 'label' => 'Slug', 'field' => 'slug'],
                ],
                'fields' => [
                    ...self::bilingualName(),
                    self::slug(),
                    self::options('type', 'Type', [
                        'government' => 'Government', 'bank' => 'Bank', 'security' => 'Security',
                        'university' => 'University', 'private' => 'Private', 'ngo' => 'NGO/INGO', 'other' => 'Other',
                    ], required: true, filter: true),
                    self::text('website', 'Website', nullable: true, format: 'url'),
                    self::text('email', 'Email', nullable: true, format: 'email'),
                    self::text('phone', 'Phone', nullable: true, max: 30),
                    self::text('address', 'Address', nullable: true),
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'examinations' => [
                'model' => Examination::class,
                'label' => 'Examinations',
                'singular' => 'Examination',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug', 'code'],
                'eager' => ['category', 'examOrganization'],
                'children' => ['levels', 'syllabusVersions', 'references'],
                'columns' => [
                    ['key' => 'category', 'label' => 'Category', 'relation' => 'category', 'field' => 'name_en'],
                    ['key' => 'organization', 'label' => 'Conducting body', 'relation' => 'examOrganization', 'field' => 'name_en'],
                    ['key' => 'code', 'label' => 'Code', 'field' => 'code'],
                    ['key' => 'mode', 'label' => 'Mode', 'field' => 'mode', 'badge' => true],
                ],
                'fields' => [
                    self::select('examination_category_id', 'Category', ExaminationCategory::class, required: true, hierarchy: true, filter: true),
                    self::select('exam_organization_id', 'Conducting body', ExamOrganization::class, nullable: true, filter: true),
                    ...self::bilingualName(),
                    self::slug(),
                    self::text('code', 'Code', nullable: true, max: 60, unique: true),
                    ...self::bilingualDescription(),
                    self::options('mode', 'Mode', [
                        'online' => 'Online', 'offline' => 'Offline', 'both' => 'Online & offline',
                    ], nullable: true, filter: true),
                    ...self::orderAndActive(),
                ],
            ],
            'exam-levels' => [
                'model' => ExamLevel::class,
                'label' => 'Levels & Positions',
                'singular' => 'Level / Position',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug', 'code'],
                'eager' => ['examination'],
                'children' => ['syllabusVersions'],
                'columns' => [
                    ['key' => 'examination', 'label' => 'Examination', 'relation' => 'examination', 'field' => 'name_en'],
                    ['key' => 'type', 'label' => 'Type', 'field' => 'type', 'badge' => true],
                    ['key' => 'code', 'label' => 'Code', 'field' => 'code'],
                ],
                'fields' => [
                    self::select('examination_id', 'Examination', Examination::class, required: true, filter: true),
                    self::options('type', 'Type', ['level' => 'Level', 'position' => 'Position'], required: true, filter: true),
                    ...self::bilingualName(),
                    self::slug(uniqueScope: ['examination_id']),
                    self::text('code', 'Code', nullable: true, max: 60),
                    self::text('qualification_en', 'Qualification (English)', nullable: true),
                    self::text('qualification_ne', 'Qualification (नेपाली)', nullable: true),
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'syllabus-versions' => [
                'model' => SyllabusVersion::class,
                'label' => 'Syllabus Versions',
                'singular' => 'Syllabus Version',
                'title_field' => 'title_en',
                'search' => ['title_en', 'title_ne', 'version_label'],
                'eager' => ['examination', 'examLevel'],
                'children' => ['items', 'subjects', 'references'],
                'columns' => [
                    ['key' => 'examination', 'label' => 'Examination', 'relation' => 'examination', 'field' => 'name_en'],
                    ['key' => 'level', 'label' => 'Level / Position', 'relation' => 'examLevel', 'field' => 'name_en'],
                    ['key' => 'version_label', 'label' => 'Version', 'field' => 'version_label', 'badge' => true],
                    ['key' => 'status', 'label' => 'Publication', 'field' => 'status', 'badge' => true],
                    ['key' => 'is_current', 'label' => 'Current', 'field' => 'is_current', 'boolean' => true],
                ],
                'fields' => [
                    self::select('examination_id', 'Examination', Examination::class, required: true, filter: true),
                    self::select('exam_level_id', 'Level / Position', ExamLevel::class, nullable: true, filter: true,
                        hint: 'Must belong to the selected examination. Leave empty for a general syllabus.'),
                    ...self::bilingualName('title'),
                    self::text('version_label', 'Version label', required: true, max: 60, hint: 'e.g. 2081, v2, Revised 2025.'),
                    self::text('effective_from_bs', 'Effective from (BS)', nullable: true, max: 20, hint: 'e.g. 2081-04-01'),
                    ['name' => 'effective_from_ad', 'label' => 'Effective from (AD)', 'type' => 'date', 'nullable' => true],
                    self::options('status', 'Publication status', [
                        'draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived',
                    ], required: true, filter: true, filterParam: 'publication'),
                    ['name' => 'is_current', 'label' => 'Current version for this examination/level', 'type' => 'checkbox',
                        'hint' => 'Only one current version per examination + level; saving unsets the previous one.'],
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'subjects' => [
                'model' => Subject::class,
                'label' => 'Subjects',
                'singular' => 'Subject',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug', 'code'],
                'eager' => [],
                'children' => ['topics', 'syllabusItems', 'syllabusVersions', 'references'],
                'columns' => [
                    ['key' => 'slug', 'label' => 'Slug', 'field' => 'slug'],
                    ['key' => 'code', 'label' => 'Code', 'field' => 'code'],
                ],
                'fields' => [
                    ...self::bilingualName(),
                    self::slug(),
                    self::text('code', 'Code', nullable: true, max: 60, unique: true),
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'topics' => [
                'model' => Topic::class,
                'label' => 'Topics',
                'singular' => 'Topic',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug'],
                'eager' => ['subject'],
                'children' => ['subtopics', 'syllabusItems'],
                'columns' => [
                    ['key' => 'subject', 'label' => 'Subject', 'relation' => 'subject', 'field' => 'name_en'],
                    ['key' => 'slug', 'label' => 'Slug', 'field' => 'slug'],
                ],
                'fields' => [
                    self::select('subject_id', 'Subject', Subject::class, required: true, filter: true),
                    ...self::bilingualName(),
                    self::slug(uniqueScope: ['subject_id']),
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'subtopics' => [
                'model' => Subtopic::class,
                'label' => 'Subtopics',
                'singular' => 'Subtopic',
                'title_field' => 'name_en',
                'search' => ['name_en', 'name_ne', 'slug'],
                'eager' => ['topic.subject'],
                'children' => ['syllabusItems'],
                'columns' => [
                    ['key' => 'topic', 'label' => 'Topic', 'relation' => 'topic', 'field' => 'name_en'],
                    ['key' => 'subject', 'label' => 'Subject', 'relation' => 'topic.subject', 'field' => 'name_en'],
                    ['key' => 'slug', 'label' => 'Slug', 'field' => 'slug'],
                ],
                'fields' => [
                    self::select('topic_id', 'Topic', Topic::class, required: true, filter: true),
                    ...self::bilingualName(),
                    self::slug(uniqueScope: ['topic_id']),
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
            'syllabus-items' => [
                'model' => SyllabusItem::class,
                'label' => 'Syllabus Items',
                'singular' => 'Syllabus Item',
                'title_field' => 'title_en',
                'search' => ['title_en', 'title_ne'],
                'eager' => ['syllabusVersion', 'subject', 'topic', 'parent'],
                'children' => ['children'],
                'columns' => [
                    ['key' => 'version', 'label' => 'Syllabus version', 'relation' => 'syllabusVersion', 'field' => 'title_en'],
                    ['key' => 'subject', 'label' => 'Subject', 'relation' => 'subject', 'field' => 'name_en'],
                    ['key' => 'topic', 'label' => 'Topic', 'relation' => 'topic', 'field' => 'name_en'],
                    ['key' => 'marks', 'label' => 'Marks', 'field' => 'marks'],
                ],
                'fields' => [
                    self::select('syllabus_version_id', 'Syllabus version', SyllabusVersion::class, required: true, filter: true),
                    self::select('subject_id', 'Subject', Subject::class, nullable: true, filter: true),
                    self::select('topic_id', 'Topic', Topic::class, nullable: true, filter: true,
                        hint: 'Topic must belong to the selected subject.'),
                    self::select('subtopic_id', 'Subtopic', Subtopic::class, nullable: true,
                        hint: 'Subtopic must belong to the selected topic.'),
                    self::select('parent_id', 'Parent item', SyllabusItem::class, nullable: true, hierarchy: true,
                        hint: 'Parent must belong to the same syllabus version.'),
                    ...self::bilingualName('title'),
                    ...self::bilingualDescription(),
                    ['name' => 'marks', 'label' => 'Marks', 'type' => 'number', 'nullable' => true, 'step' => '0.01', 'min' => 0],
                    ...self::orderAndActive(),
                ],
            ],
            'references' => [
                'model' => ExaminationReference::class,
                'label' => 'Examination References',
                'singular' => 'Reference',
                'title_field' => 'title_en',
                'search' => ['title_en', 'title_ne', 'publisher'],
                'eager' => ['referenceable'],
                'children' => [],
                'columns' => [
                    ['key' => 'type', 'label' => 'Type', 'field' => 'type', 'badge' => true],
                    ['key' => 'target', 'label' => 'Attached to', 'relation' => 'referenceable', 'field' => 'display'],
                    ['key' => 'publisher', 'label' => 'Publisher', 'field' => 'publisher'],
                ],
                'fields' => [
                    self::options('referenceable_type', 'Attached to (type)', [
                        'examination' => 'Examination', 'syllabus_version' => 'Syllabus version', 'subject' => 'Subject',
                    ], required: true, filter: true),
                    ['name' => 'referenceable_id', 'label' => 'Attached to (record)', 'type' => 'select',
                        'required' => true, 'reference_target' => true,
                        'hint' => 'Choose the examination, syllabus version or subject this reference belongs to.'],
                    ...self::bilingualName('title'),
                    self::options('type', 'Reference type', [
                        'official_notice' => 'Official notice', 'official_syllabus' => 'Official syllabus',
                        'website' => 'Website', 'book' => 'Book', 'document' => 'Document', 'other' => 'Other',
                    ], required: true, filter: true),
                    self::text('url', 'URL', nullable: true, format: 'url', hint: 'Provide a URL and/or upload a document.'),
                    ['name' => 'document', 'label' => 'Document (PDF/image, max 10 MB)', 'type' => 'file', 'nullable' => true,
                        'hint' => 'Official public material; stored on the public disk.'],
                    self::text('publisher', 'Publisher', nullable: true),
                    ['name' => 'published_date', 'label' => 'Published date', 'type' => 'date', 'nullable' => true],
                    ...self::bilingualDescription(),
                    ...self::orderAndActive(),
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? abort(404);
    }

    public static function isContentModule(string $key): bool
    {
        return in_array($key, self::CONTENT_MODULES, true);
    }

    // ---- field spec helpers -------------------------------------------------

    /** @return list<array<string, mixed>> */
    private static function bilingualName(string $prefix = 'name'): array
    {
        $label = $prefix === 'title' ? 'Title' : 'Name';

        return [
            ['name' => $prefix.'_en', 'label' => $label.' (English)', 'type' => 'text', 'required' => true, 'max' => 255, 'bilingual' => 'en'],
            ['name' => $prefix.'_ne', 'label' => $label.' (नेपाली)', 'type' => 'text', 'required' => true, 'max' => 255, 'bilingual' => 'ne'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function bilingualDescription(): array
    {
        return [
            ['name' => 'description_en', 'label' => 'Description (English)', 'type' => 'textarea', 'nullable' => true],
            ['name' => 'description_ne', 'label' => 'Description (नेपाली)', 'type' => 'textarea', 'nullable' => true],
        ];
    }

    /** @param list<string> $uniqueScope */
    private static function slug(array $uniqueScope = []): array
    {
        return ['name' => 'slug', 'label' => 'Slug', 'type' => 'text', 'required' => true, 'max' => 255,
            'slug' => true, 'unique' => true, 'unique_scope' => $uniqueScope,
            'hint' => 'Lowercase letters, numbers and hyphens. Used in public URLs.'];
    }

    /** @return list<array<string, mixed>> */
    private static function orderAndActive(): array
    {
        return [
            ['name' => 'sort_order', 'label' => 'Sort order', 'type' => 'number', 'nullable' => true, 'min' => 0, 'step' => '1'],
            ['name' => 'is_active', 'label' => 'Active (visible in public directory)', 'type' => 'checkbox'],
        ];
    }

    private static function text(string $name, string $label, bool $required = false, bool $nullable = false,
        int $max = 255, ?string $format = null, bool $unique = false, ?string $hint = null): array
    {
        return array_filter([
            'name' => $name, 'label' => $label, 'type' => 'text', 'required' => $required,
            'nullable' => $nullable, 'max' => $max, 'format' => $format, 'unique' => $unique, 'hint' => $hint,
        ], fn ($v) => $v !== null && $v !== false);
    }

    /** @param array<string, string> $options */
    private static function options(string $name, string $label, array $options, bool $required = false,
        bool $nullable = false, bool $filter = false, ?string $filterParam = null): array
    {
        return array_filter([
            'name' => $name, 'label' => $label, 'type' => 'select', 'options' => $options,
            'required' => $required, 'nullable' => $nullable, 'filter' => $filter, 'filter_param' => $filterParam,
        ], fn ($v) => $v !== null && $v !== false);
    }

    private static function select(string $name, string $label, string $model, bool $required = false,
        bool $nullable = false, bool $hierarchy = false, bool $filter = false, ?string $hint = null): array
    {
        return array_filter([
            'name' => $name, 'label' => $label, 'type' => 'select', 'model' => $model,
            'required' => $required, 'nullable' => $nullable, 'hierarchy' => $hierarchy,
            'filter' => $filter, 'hint' => $hint,
        ], fn ($v) => $v !== null && $v !== false);
    }
}
