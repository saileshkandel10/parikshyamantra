# Phase 3 Report — Admin Dashboard and Examination Directory

Date: 2026-12-13 (Asia/Katmandu)

## Completed

- **Admin dashboard** with real counts: students, teachers (distinct
  internal/external/assistant), institutions, examinations, pending
  approvals (teacher + institution, linked to queues), recent activity
  (audit logs), examinations-by-category and users-by-group breakdowns.
  Courses/tests/revenue show honest 0 / NPR 0.00 with "not yet available"
  notes (LMS/Finance phases not built). Permission-gated cards (revenue
  needs `finance.view`, etc.).
- **10 directory modules** with full CRUD: examination categories (tree),
  exam organizations (conducting bodies), examinations, exam levels &
  positions, syllabus versions, subjects, topics, subtopics, syllabus
  items (tree), examination references (morph to examination / syllabus
  version / subject, URL and/or public-disk document upload).
- Bilingual EN/NE names (both required), slugs (scoped uniqueness),
  parent-child relationships with cycle prevention, chain-consistency
  validation, search/filter/sort/pagination, bulk
  activate/deactivate/delete/restore, single status toggle, soft delete
  with child-count warning, trash + restore, Super-Admin-only force
  delete blocked by existing children, audit logs on every write.
- **Syllabus versions**: draft/published/archived, single `is_current` per
  examination+level, version-label uniqueness incl. NULL level,
  publish-&-set-current action, subject attachment with full/pass marks
  and weightage (pass ≤ full validated), attach/edit/detach UI.
- **Permissions**: `directory.view/manage/delete` added (29 total).
  Academic/Examination Managers manage; Question Reviewer view-only;
  Content Editor views all and manages syllabus-content modules via
  `content.manage`; force delete Super-Admin-only.
- **Seeding**: only 10 illustrative top-level categories (EN+NE),
  idempotent. No organizations/examinations/syllabi/subjects invented.
- **Public directory**: `/examinations`, `/examinations/category/{slug}`,
  `/examinations/{slug}` — active records only, published+current syllabus
  with subject marks and nested outline, references, SEO meta, honest
  empty states, inactive/draft/trashed excluded or 404.
- **Reusable UI**: `AdminDataTable`, `FilterBar`, `BulkActionBar`,
  `ConfirmModal`, `StatusBadge`, `BilingualNameFields`, `SlugInput`,
  `ParentSelect`, `DirectoryField`, `SyllabusSubjectsManager`, `StatCard`,
  `BarBreakdown`; generic Admin Directory Index/Form/Show pages driven by
  `app/Domain/Examination/DirectoryModules.php`; sidebar Examination
  Directory section; public nav Examinations link.

## Tables

New: `examination_categories`, `exam_organizations`, `examinations`,
`exam_levels`, `subjects`, `syllabus_versions`,
`syllabus_version_subject`, `topics`, `subtopics`, `syllabus_items`,
`examination_references` — FKs, indexes, soft deletes,
created_by/updated_by, MySQL-compatible.

## Verification (evidence)

- `migrate:fresh --seed` on SQLite: 7/7 migrations, roles/permissions +
  10 illustrative categories seeded.
- `php artisan test`: **78 passed, 984 assertions** (53 Phase 1+2 +
  25 new Phase 3: dashboard counts/revenue gating, CRUD smoke for all
  10 modules incl. delete/restore/audit, category cycle prevention,
  seeder idempotency, bulk/toggle, search/filter/pagination, force-delete
  guard, permission matrix incl. reviewer view-only and content-editor
  scope, syllabus publish/current uniqueness, subject attach marks,
  item chain validation, reference URL/document, public active/published
  visibility and 404s).
- `npm run build`: success.
- Route count and served curl checks: see final delivery report.

## Limitations

- Courses/tests/revenue are honest zeros until LMS/Finance phases.
- MySQL/Redis unverified locally (SQLite-verified only).
- No Inertia SSR or visual screenshot QA.
- Reference documents are public-disk by design (official public
  material); private exam material belongs on the private disk in later
  phases.

## Next steps

Phase 4 per user prompt (suggested: question bank foundation building on
subjects/topics/subtopics and syllabus items).
