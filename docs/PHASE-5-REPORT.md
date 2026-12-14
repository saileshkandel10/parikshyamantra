# Phase 5 Report — Complete Online Examination Engine

## Completed
- **Test builder** (`/admin/tests`, `/teacher/tests`): full configuration
  (examination/syllabus mapping, duration, total/passing marks, negative
  marking modes, question-count target, attempts, free/paid, availability
  window, result visibility, answer-key release, shuffling,
  multiple-select scoring, language), sections, manual question picker
  (published only), random rules with pool counts + generate/regenerate
  (insufficient pool = error, no partial fill), preview with owner
  answer-key toggle, approval workflow (creator cannot self-approve),
  immutable published versions, attempts/results list + manual release.
- **Exam interface** (`/student/tests`, distraction-free attempt page):
  server-synced countdown, question palette (answered/marked/unanswered),
  prev/next, mark for review, clear answer, per-type answer controls,
  passage/images, EN/NE/bilingual toggle, debounced auto-save with save
  status, localStorage offline queue + reconnect retry, session-expiry
  re-login prompt, before-unload warning, submit confirmation summary,
  auto-submit on expiry, refresh resumes exact state.
- **Evaluation**: server-side scoring for all types (partial
  multiple-select, proportional matching, numerical tolerance), negative
  marking, correct/incorrect/unattempted counts, subject-wise analysis,
  rank/percentile, result + answer-key release rules, explanations on
  release, re-evaluation workflow with audited key overrides + recompute.
- **Security**: server-authoritative timer (15s save grace), ownership on
  every attempt endpoint, attempt state machine, idempotent submission,
  revision-checked saves (409 reconciliation), rate limiting, duplicate
  start resumes, answer keys never in attempt payloads, immutable
  snapshots, suspicious-activity events (IP/UA change, unauthorized
  access, duplicate start, expiry).
- Permissions: 9 new `tests.*` (45 total). Dashboard total-tests is real.
- Docs: `docs/EXAMINATION-ENGINE.md`. No seeded tests/questions.
  Paid access is configuration + locked state only.

## Verification
- `migrate:fresh --seed` (SQLite): all migrations incl.
  `2026_12_14_100000_create_examination_engine_tables`; 15 roles,
  45 permissions, 10 categories, 0 users/questions/tests.
- `php artisan test`: **99 passed, 1369 assertions** (87 prior + 12 new
  integration tests: builder/approval/self-approve block, random
  selection + insufficient pool, publish immutability, start rules
  (paid/window/max-attempts/duplicate-resume/org isolation), no answer
  keys in payload, save/refresh/revision-conflict, double submission
  idempotency + negative marking, timeout auto-submit + expire command,
  expired session 401 + re-login resume + unauthorized 403s, scoring
  all types, result visibility/key release/rank/subject analysis,
  re-evaluation override, 20 simultaneous students).
- `npm run build`: success. `database/vercel-seed.sql` regenerated and
  verified in fresh SQLite: 15/45/10/0/0/0, secret scan clean.

## Limitations
- Paid tests locked until payments phase; Vercel ephemeral DB —
  attempts reset on cold start, NOT for real exams until Neon/MySQL +
  Redis connected. No proctoring/websockets (polling sync).
  MySQL unverified locally.

## Next steps
1. Phase 6 per user prompt (suggested: courses/LMS or payments to unlock
   paid tests).
2. Connect permanent DB + SMTP/SMS before real exams/users.
