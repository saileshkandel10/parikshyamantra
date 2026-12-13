# Phase 4 Report — Question Bank

## Completed

- Question types: single-choice, multiple-select, true/false (auto
  bilingual options), matching, numerical. Image-based and
  passage-based are capabilities on any type (private-disk images,
  reusable passages).
- Bilingual EN/NE translations (stem + explanation), language modes
  en/ne/bilingual with validation; marks/negative marks; difficulty;
  subject/topic/subtopic/syllabus-item/examination/category/reference
  mapping with chain validation; tags; sources (title/URL/year BS+AD).
- Academic workflow Draft → Submitted → Under Review → Approved →
  Published, with reject/request-correction (comment required),
  reviewer assignment, assigned-only reviewer queue, review comments.
- Immutable version history: full snapshot + content hash on every
  create/edit; publishing pins the published version; editing a
  published question creates a new draft version while the published
  snapshot stays preserved. `snapshotForAttempt()` for future attempts.
- Duplicate detection: normalized hash exact match (blocked unless
  audited override) + Jaccard similarity ≥ 0.85 in same subject;
  check endpoint never leaks private stems.
- CSV import (template, drafts, row report, duplicates skipped,
  slug resolution) and XLSX import via ZipArchive/SimpleXML when the
  zip extension exists (graceful CSV fallback message otherwise).
  Bulk export CSV (UTF-8 BOM) + JSON, scope- and key-gated.
- Permissions: 9 `questions.*` (36 total). Teachers manage own only;
  reviewers assigned only; students/institution roles none.
  Answer keys stripped for unauthorized users everywhere; images
  served only via authorized routes from the private disk.
- UI under `/admin/questions` and `/teacher/questions`: filtered
  index + bulk actions, dynamic form, detail with version history and
  review panel, review queue, import, passages CRUD. Sidebar links in
  both portals. No seeded/sample questions.

## Verification

- `migrate:fresh --seed` (SQLite): all migrations incl.
  `2026_12_13_150000_create_question_bank_tables`; 15 roles,
  36 permissions, 10 categories, 0 users, 0 questions.
- `php artisan test`: **87 passed, 1114 assertions** (78 prior + 9 new
  question-bank tests covering every type + validation, bilingual and
  chain validation, full workflow incl. assigned-only review and
  correction/resubmit, publish + snapshot immutability, teacher/org
  isolation with answer-key stripping, student 403, duplicate
  block/override/similar/no-leak, CSV import report + export scope,
  private image serving, passage attach, permission matrix).
- `npm run build`: success.
- `database/vercel-seed.sql` regenerated (new schema + 36 permissions,
  still 0 users/questions, secret scan clean) and verified by loading
  into a fresh SQLite (15/36/10/0/0).

## Limitations

- XLSX import requires PHP `zip` extension (production); locally it
  returns a clear CSV fallback error. No `gd` locally: image checks
  are mime/extension/size only.
- Vercel temporary database: live-created questions reset on cold
  start until Neon/MySQL is connected. MySQL/Redis still unverified
  locally (SQLite-verified, MySQL-compatible migrations).
- No exam-taking/tests/courses/payments yet (future phases); attempt
  snapshot contract is documented in `docs/QUESTION-BANK.md`.

## Next steps

1. Phase 5 per user prompt (suggested: test/exam builder on published
   questions using attempt snapshots).
2. Connect permanent database (Neon/MySQL) + SMTP/SMS before real use.
