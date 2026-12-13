# Question Bank (Phase 4)

Centralized, reusable, bilingual (English/Nepali) question bank with
academic approval, immutable version history, duplicate detection,
CSV/XLSX import and bulk export. No sample questions are seeded.

## Question types

`single_choice`, `multiple_select`, `true_false` (auto bilingual
True/False — सत्य/असत्य options), `matching` (left/right pairs),
`numerical` (answer + tolerance + unit).

**Image-based** and **passage-based** are capabilities on any type, not
separate types: attach `question_images` (and per-option images) and/or
a reusable `question_passages` record to any question.

## Data model

- `questions` — uuid, code, type, status, difficulty
  (easy/medium/hard/expert), marks, negative_marks, subject (required) /
  topic / subtopic / syllabus item / examination / category / reference
  mapping (chain-validated: topic ∈ subject, subtopic ∈ topic),
  passage, owner (`created_by`), `organization_id`, visibility
  (private/organization/platform), language_mode (en/ne/bilingual),
  numeric answer/tolerance/unit, source title/URL/year BS+AD,
  `duplicate_hash`, `current_version`, `published_version_id`, soft deletes.
- `question_translations` — stem + explanation per locale (unique
  question+locale). Bilingual mode requires both stems.
- `question_options` + `question_option_translations` — `is_correct`
  is the answer key. Single-choice/true-false: exactly 1 correct;
  multiple-select: ≥1 (UI warns if all correct).
- `question_match_pairs` — left/right EN+NE; the pairing itself is the key.
- `question_images` — private disk only, served via authorized
  controller routes; option images likewise. Never public URLs.
- `tags` + `question_tag` — free tagging, create-on-attach, slug-normalized.
- `question_versions` — immutable snapshots (see below).
- `question_reviews` — reviewer assignments + decisions;
  `question_review_comments` — discussion thread.
- `question_passages` — reusable passages, owner/organization scoped.

## Academic approval workflow

```
Draft → Submitted → Under Review → Approved → Published
                     ↘ Rejected (comment required)
                     ↘ Correction Requested (comment required) → owner edits → resubmit
```

Managers/admins assign reviewers (`questions.assign-reviewer`);
assignment moves submitted → under_review. Reviewers see and act only
on their assigned queue; managers/admins see all pending (with an
unassigned filter). Publishing requires `questions.publish` and status
approved. All transitions, assignments, imports, exports and duplicate
overrides are audit-logged.

## Version history & historical attempts (critical rule)

Every content create/edit writes a new `question_versions` row in the
same transaction containing the **full snapshot**: translations,
options with correct flags and image paths, match pairs, numeric
config, marks/negative marks, difficulty, mapping ids, tags, passage
snapshot and source — plus a SHA-256 `content_hash`. Version rows are
immutable (model events reject update/delete).

Publishing pins `published_version_id` to the current version. Editing
a published question creates a new version and returns status to draft
(UI shows "unpublished changes"); the published snapshot never changes.

**Future exam attempts must store**
`QuestionSnapshotService::snapshotForAttempt($question)` — version id,
version number, content hash and the snapshot array — so historical
results preserve the exact question content and answer configuration
even after later edits. Never re-read the live question row to grade or
display a historical attempt.

## Permissions & answer-key protection

New permissions (36 total): `questions.view/create/update/delete/
review/publish/import/export/assign-reviewer`.

| Role | Question bank access |
|---|---|
| Super Admin / Admin | All |
| Academic / Examination Manager | view, create, update, delete, review, publish, import, export, assign-reviewer |
| Question Reviewer | review — assigned queue only |
| Internal / External / Assistant Teacher | create, update, delete, import, export — **own questions only** |
| Content Editor | create, update, delete, import, export — own only |
| Student / Institution roles | None (institution teachers act via teacher roles + org membership) |

`QuestionPolicy`: view = owner, assigned reviewer, `questions.view`
platform scope, or active member of the owning organization when
visibility=organization. **Answer keys** (`is_correct`, match pairing,
numeric answer, explanation) are exposed only to owner, assigned
reviewer and managers/admins (`canViewAnswerKey`); serializers strip
them otherwise, matching sides are shown unpaired, and there are no
public question pages. Export includes keys only with
`questions.export` + per-question key access.

## Duplicate detection

`DuplicateQuestionService`: normalized-stem SHA-256 (lowercase,
punctuation/whitespace stripped, both locales) for exact matches plus
token Jaccard similarity ≥ 0.85 within the same subject. Exact
duplicates block save/import unless the author confirms override
(audit-logged). The form check endpoint returns stem previews only for
questions the user may view; otherwise counts only.

## Import / export

Import page with downloadable CSV template. Columns:
`type, subject_slug, topic_slug, difficulty, marks, negative_marks,
language_mode, stem_en, stem_ne, explanation_en, explanation_ne,
option1..6_en/ne, correct_options` (1-based, e.g. `1` or `1,3`),
`numeric_answer, numeric_tolerance, numeric_unit_en/ne,
match_left_en/ne, match_right_en/ne` (pipe-separated), `tags`
(pipe-separated), `source_title, source_url`.

CSV import is fully working. XLSX import uses a minimal
ZipArchive+SimpleXML reader (first sheet) when the PHP `zip`
extension is available (production builds); otherwise it fails
gracefully asking for CSV — no heavy spreadsheet package is used.
Imports create **drafts owned by the importer**, resolve subject/topic
by slug (unknown = row error, never invented), skip duplicates, and
report imported/skipped counts with row-level errors.

Bulk export of selected/filtered questions to CSV (UTF-8 BOM so Excel
renders Nepali) and JSON, scope-checked (teachers export own only).

## UI

Same pages under `/admin/questions…` and `/teacher/questions…`
(portal-aware layout/sidebar): index with search/type/status/
difficulty/subject/topic/tag/scope filters + bulk submit/delete/export;
dynamic form by type with EN/NE/bilingual-preview tabs, options and
matching builders, passage select + inline create, image uploads,
cascading subject/topic/subtopic selects, tags, duplicate warning;
detail with language toggle, gated answer key, version history with
snapshot viewer, review panel, assign reviewer, comments; review
queue; import with report; passages CRUD.

## Limitations

- XLSX import needs the `zip` extension; local PHP also lacks `gd`
  (image validation is mime/extension/size only, no resizing).
- On Vercel's temporary self-seeding SQLite fallback, question data
  created live resets on cold start until Neon/MySQL is connected
  (see `docs/DEPLOYMENT.md`).
