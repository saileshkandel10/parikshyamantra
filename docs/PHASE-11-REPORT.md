# Phase 11 Report — Analytics & AI Learning

## Delivered

- **Student analytics**: subject/topic/difficulty accuracy with previous-period
  trends, weak-topic severity, time-per-question tracking (client active
  seconds on autosave, server-clamped to attempt duration) with
  fastest/slowest and pacing insight, negative-mark loss, score trend +
  rolling average, improvement, 12-week consistency heatmap, learning
  history, spaced-repetition revision due, recommendations, date filters,
  CSV export.
- **Teacher analytics**: own enrollments/trend, completion, test
  performance, question difficulty index, engagement, earnings trend/by
  course — own data only.
- **Institution analytics**: participation, score-band distribution,
  period comparative progress, batch ranking — org-isolated.
- **Admin analytics**: DAU/WAU/MAU, registrations, course sales, exam
  participation, teacher performance, institutional activity; revenue
  finance-gated; CSV export.
- **AI layer**: OpenAI-compatible client (`AI_API_KEY`/`AI_BASE_URL`/
  `AI_MODEL`), clearly-labeled basic mode without a key, admin settings
  (toggles, daily per-user limit, usage), usage logs with prompt hash only.
- **Assistant** with goals/weak-topic context, active-exam refusal and
  not-an-official-answer disclaimer on every response.
- **Draft question generation**: preview + select, saved as draft +
  `ai_review_required`, duplicate check, never auto-published; basic-mode
  cloze from source text.
- **Explanation drafts** applied only after reviewer approval; student
  "Explain this" gated on result + answer-key release.
- **Summarization** (text/material/txt/md/pdf) with key points, flashcards,
  self-check; extractive fallback.
- **Study planner** from goal/syllabus/weak topics with check-off,
  progress and daily reminder command.
- Demo: submitted demo attempt with time data; assistant basic mode works
  with demo logins. Demo mode remains ON.

## Verification

- 10 new tests (analytics math/time clamp/consistency/trends, teacher/
  admin/institution scoping, basic-mode labeling + disclaimer, active-exam
  refusal, generated questions draft+review-required+never published,
  explanation approval flow + student gate, extractive summarization,
  planner generation/check-off/isolation, rate limit, mock AI HTTP
  success/failure, AI settings central-admin only).
- Full suite: 188 passed (2,550 assertions); prior 178 green. Frontend build OK (app-D0hg9RCs.js).
- `migrate:fresh --seed`: 17 roles, 78 permissions, 129 tables in
  regenerated `database/vercel-seed.sql`, reload-verified, 0 users,
  secret-scan clean.

## Limitations

- Full AI requires an API key; basic mode is rule-based/extractive and
  labeled as such.
- Ephemeral Vercel DB/storage until Neon/MySQL + persistent storage;
  planner reminder cron needs a permanent host.
- Demo Super Admin still active — disable demo mode before real users.
