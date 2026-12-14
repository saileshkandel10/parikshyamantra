# Examination Engine (Phase 5)

Reusable online examination engine: test builder, approval workflow,
immutable published versions, server-authoritative attempts and scoring,
results, ranking and re-evaluation. No courses/payments yet — paid tests
are configuration + locked state only.

## Core principles
- **Server-authoritative timer and scoring.** JavaScript only displays
  the countdown (synced to server time) and auto-saves. Expiry and all
  scoring decisions happen on the server.
- **Answer keys never reach students** during an attempt: attempt
  question snapshots are student-safe (no `is_correct`, no explanation,
  no numeric answer); keys live in a separate `answer_key` column that
  is hidden from serialization and only sent on the result page when
  the answer-key release rule allows it.
- **Published test = immutable snapshot** (`test_versions`, model-guarded
  against update/delete). Editing a published test returns it to draft
  with an "unpublished changes" badge; the live snapshot is unchanged
  until a new version is approved and published.
- **Attempts preserve exact content**: each `attempt_questions` row
  stores the student-safe snapshot, the answer key, marks/negative
  marks and the question version id/hash from the published test
  version. Later question/test edits never change historical attempts.
- **Idempotent submission** and ownership checks on every attempt
  endpoint; unauthorized access is logged to `attempt_events`.

## Test builder
Config: examination/category/syllabus mapping, organization visibility,
duration, total marks (computed), passing marks or percentage,
negative marking mode (`none` / `per_question` / `global`), question
count target, max attempts (null = unlimited), free/paid + price (NPR),
availability window, result visibility
(`immediate`/`after_end`/`manual`/`hidden` — hidden/manual both need a
manager "release results" action), answer-key release
(`immediate`/`after_result`/`never`/`on_date`), shuffle
questions/options, multiple-select scoring, language mode.
Sections group questions. Questions are added manually (published only)
or generated from random rules (subject/topic/subtopic/difficulty/type
filters); regeneration replaces only random picks and an insufficient
pool is a clear error — never a silent partial fill.
Workflow: Draft → Submitted → Under Review → Approved → Published,
with reject / request-correction (comment required). The creator
cannot approve their own test (Super Admin excepted). Publish
readiness: ≥1 question, all published, count target met, passing ≤
total, duration > 0, sane window, paid price set.

## Attempt engine
State machine: `in_progress → submitted | auto_submitted` (terminal).
Start checks published status, window, visibility/organization
isolation, paid lock and max attempts; an existing in-progress attempt
is resumed instead of duplicated (event logged). `expires_at` is set
by the server; saves after expiry + 15s grace auto-submit and return
410. Answer saves carry a client revision — stale revisions get 409
with the server answer for reconciliation (concurrent saves / offline
queue). The exam UI auto-saves with debounce, queues answers in
localStorage while offline, retries on reconnect, warns before unload,
and prompts re-login in a new tab on session expiry (401) without
losing queued answers. Refresh resumes exact state. Submission is
idempotent (repeat calls return the evaluated attempt; one evaluation).
`php artisan exams:expire-attempts` (scheduled every minute)
auto-submits expired attempts. Rate limits: start 10/min, save/sync
120/min, submit 10/min. IP / user-agent changes and unauthorized
access are logged as suspicious events (not blocked).

## Scoring (server only)
- Single-choice / true-false: exact option.
- Multiple-select: `all_or_nothing`, or `partial` =
  marks × max(0, (correct picks − wrong picks) / total correct).
- Matching: marks × correct pairs / total pairs.
- Numerical: |answer − key| ≤ tolerance (inclusive).
- Negative marks only for incorrect attempted answers that earned no
  credit; unattempted = 0. Override order: per-question override →
  global → question's own negative marks (mode `per_question`).
Results include correct/incorrect/unattempted counts, subject-wise
analysis, and rank/percentile among best attempt per user on the same
test version (percentile = % of ranked users below).

## Re-evaluation
After result release a student may request re-evaluation (reason
required, one open at a time). Managers (`tests.reevaluate.manage`)
review in `/admin/reevaluations`, may override answer keys per attempt
question (original key/snapshot preserved, override + reason stored),
recompute the score, and record old/new score. All steps audited.

## Permissions (9 new `tests.*`, 45 total)
Managers/admins full; internal/external teachers create/manage/publish
their own tests and view own results; assistant teachers create/manage
own but cannot publish; question reviewers review submitted tests;
students attempt + view own results; institution roles none directly.

## Limitations
Paid tests stay locked until the payments phase. On Vercel the
database is still the ephemeral self-seeding SQLite fallback — attempts
reset on cold start, so **do not run real exams until Neon/MySQL +
Redis are connected**. No proctoring or websockets (30s polling sync).
MySQL unverified locally (SQLite-verified, MySQL-compatible migrations).
