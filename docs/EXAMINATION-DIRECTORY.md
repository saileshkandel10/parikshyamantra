# Examination Directory (Phase 3)

Admin dashboard with real counts plus a fully database-driven examination
directory: categories are **never hardcoded** in application logic, and
administrators can create/rename/deactivate/delete categories (and every
other directory record) from the admin UI without developer involvement.

## Dashboard (`/admin`)

Real counts only: students (Student role), teachers (internal + external +
assistant, distinct users), institutions (platform organizations),
examinations, pending teacher + institution approvals (linked to queues),
recent activity (latest audit logs), examinations-by-category and
users-by-group breakdowns (CSS bars). Courses, tests and revenue modules do
not exist yet, so they show an honest **0 / NPR 0.00** with a
"not yet available" note — never invented numbers.

Permission gating: user counts need `users.view`, institutions
`organizations.view`, examinations `directory.view`, revenue `finance.view`
(Accountant/Admin/Super Admin), pending approvals the respective review
permissions, recent activity `audit.view`. Hidden cards are `null` in props.

## Data model

```
examination_categories (tree: parent_id self-FK)
  └─ examinations ── exam_organizations (conducting bodies, optional)
        ├─ exam_levels (type: level | position, slug unique per examination)
        └─ syllabus_versions (status draft|published|archived, is_current,
        │                     version_label unique per examination+level)
        │     ├─ syllabus_version_subject ── subjects (full/pass marks, weightage)
        │     └─ syllabus_items (tree: parent_id; optional subject/topic/subtopic)
        └─ examination_references (morph: examination | syllabus_version | subject)
subjects ── topics ── subtopics
```

All 10 tables: bilingual `name_en`/`name_ne` (or `title_en`/`title_ne`,
both required), slug (format-validated, unique globally or scoped to the
parent), `description_en`/`description_ne`, `sort_order`, `is_active`,
soft deletes, `created_by`/`updated_by`, FKs and indexes. MySQL-compatible;
verified locally on SQLite.

Invariants enforced in `app/Domain/Examination/DirectoryService.php`:

- Category and syllabus-item trees: no self-parent, no cycles; syllabus
  item parent must belong to the same syllabus version.
- Syllabus item chain: topic must belong to subject, subtopic to topic.
- Syllabus version level must belong to the same examination; version label
  unique per examination+level **including NULL level** (DB index cannot
  enforce the NULL case on MySQL); exactly one `is_current` per
  examination+level (saving/publishing unsets the previous); `published_at`
  stamped on first publish.
- Subject attachment marks: `pass_marks ≤ full_marks`, weightage 0–100.
- References require a URL **and/or** an uploaded document (PDF/image,
  ≤10 MB, public disk — official public material; replaced/removed files
  are deleted; force delete removes the file). Morph aliases:
  `examination`, `syllabus_version`, `subject`.

## Permissions

New permissions `directory.view`, `directory.manage`, `directory.delete`
(catalogue now 29; see `docs/IDENTITY.md`). One `DirectoryPolicy`
authorizes all 10 modules (module key passed to `authorize()`):

| Role | Directory access |
|---|---|
| Super Admin | Everything + force delete (Super-Admin-only) |
| Admin | View/manage/delete (not force delete) |
| Academic Manager, Examination Manager | View/manage/delete |
| Question Reviewer | View only |
| Content Editor | View all; manage + delete syllabus-content modules only (subjects, topics, subtopics, syllabus items, references) via `content.manage` |
| Accountant, Support Agent, teachers, students, institution roles | No admin directory access |

## Admin UI

Shared generic CRUD driven by the declarative module registry
`app/Domain/Examination/DirectoryModules.php` (fields, columns, filters,
search, child guards) — one `DirectoryController`, one `DirectoryRequest`
base with a thin controller + Form Request per module, and shared Vue
components (`AdminDataTable`, `FilterBar`, `BulkActionBar`, `ConfirmModal`,
`StatusBadge`, `BilingualNameFields`, `SlugInput` with auto-suggest,
`ParentSelect` with tree indentation, `DirectoryField`,
`SyllabusSubjectsManager`, `StatCard`, `BarBreakdown`).

Every module: search (EN/NE/slug/code), status filter
(active/inactive/trashed) + module filters, sorting, pagination with query
string, create/edit bilingual forms, detail page with related records,
single activate/deactivate, soft delete with child-count warning, trash +
restore, Super-Admin force delete blocked while children exist, bulk
activate/deactivate/delete/restore, and audit logs for every
create/update/delete/restore/force-delete/toggle/bulk/publish/attach action
(`directory.{module}.*`).

Syllabus version detail page additionally: **Publish & set current** action
and subject attachment manager (attach with marks, edit marks, detach).

## Seeding

`ExaminationCategorySeeder` seeds **only** 10 illustrative top-level
categories (Government & Loksewa, Banking & Finance, Security Forces,
Teaching, Health, NGO/INGO, Private Sector, Entrance, School, Professional)
with EN+NE names, idempotently by slug. They are starter labels, not
official data. **No** exam organizations, examinations, levels, syllabi,
subjects or references are seeded — official content must be entered by
administrators from official sources. No official syllabi are invented.

## Public directory (SEO)

- `/examinations` — active categories with examination counts, search +
  category filter over active examinations.
- `/examinations/category/{slug}` — active category (incl. descendant
  examinations), children chips, search.
- `/examinations/{slug}` — examination detail: conducting body, levels &
  positions, **published + current** syllabus versions with subject marks
  table and nested syllabus outline, official references.

Only active records in active categories are visible; draft/archived/
non-current syllabus versions and inactive/trashed records are excluded or
404. Meta title/description via Inertia `Head`; "Examinations" in public nav.

## Limitations

Courses/tests/revenue are honest zeros until the LMS/Finance phases.
MySQL/Redis unverified locally (SQLite-verified, MySQL-compatible
migrations). No SSR or visual screenshot QA yet.
