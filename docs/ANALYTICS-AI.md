# Analytics & AI Learning (Phase 11)

## Analytics — all real data, honest empty states

- **Student** (`/student/analytics`, 7/30/90/all-day filter, CSV export):
  subject-wise and topic-wise accuracy with trend vs the previous period,
  weak-topic detection (≥3 attempted, severity critical/weak/improving),
  difficulty accuracy, **time per question** (client tracks active seconds
  per question during the attempt, sent on autosave; server clamps to the
  attempt duration and never decreases), fastest/slowest, time-vs-accuracy
  insight, negative-mark loss, score trend with rolling average,
  first-vs-recent improvement, study consistency (12-week heatmap, active
  days/week, consistency score, streak), learning history, spaced-repetition
  revision-due topics, and goal/weak-topic recommendations with reasons.
- **Teacher** (`/teacher/analytics`): own courses only — enrollments and
  trend, completion rates, avg progress; own tests — attempts, avg score,
  pass rate, per-question difficulty index (% correct + avg time);
  engagement (lesson completions, assignment submissions, live classes,
  announcements); earnings trend and by course (own ledger rows only).
- **Institution** (org analytics): batch comparative performance, student
  participation (active %), examination result distribution (score bands),
  period-vs-previous comparative progress, batch ranking — strictly
  organization-scoped.
- **Admin** (`/admin/analytics`, `analytics.view`, CSV export): DAU/WAU/MAU
  (login history + learning activity), registrations trend, course sales,
  exam participation/completion/avg score, teacher performance,
  institutional activity. Revenue trend/by product type is additionally
  finance-gated (`finance.view`).

## AI layer

OpenAI-compatible chat completions (`config/ai.php`). Works with OpenAI,
OpenRouter and compatible providers.

### Connect full AI

Set in the server environment and redeploy:

```
AI_PROVIDER=openai_compatible
AI_API_KEY=<your key>
AI_BASE_URL=https://api.openai.com/v1   # or https://openrouter.ai/api/v1
AI_MODEL=gpt-4o-mini                    # provider model name
AI_DAILY_USER_LIMIT=50                  # default; admin can override
```

**Without a key** the platform runs in **basic mode**, always labeled
"Smart Assistant (basic mode — connect AI key for full AI)": rule-based
assistant over real platform data, extractive summarization, cloze draft
questions from source text, rule-based planner. Basic mode never pretends
to be an LLM.

Central admin controls (`/admin/ai-settings`, `ai.manage`): provider/model/
masked-key status, per-feature toggles (assistant, question generation,
explanations, summarization, planner), daily per-user limit, usage by
feature. Usage logs store **only a prompt hash** — never prompt content —
plus feature, provider, estimated tokens, status and latency.

### Features & guardrails

- **Study assistant** (`/student/assistant`): conversations, context from
  goals/weak topics/recent scores/enrolled courses, real resource
  recommendations, EN/NE. **Refuses help with questions from an active
  in-progress attempt.** Every response carries: "AI-generated — verify
  with official sources; not an official government answer."
- **Draft question generation** (teacher/admin): subject/topic/difficulty/
  type/count/source text → validated preview → selected items saved as
  **DRAFT** questions with `source=ai_generated` and
  `ai_review_required=true`, AI badge in lists, duplicate check applied.
  They enter the normal review workflow and are **never auto-published**.
  Basic mode requires source text (extractive cloze drafts).
- **Answer explanations**: teacher/reviewer generates a draft explanation;
  it applies to the question **only after reviewer approval**. Student
  "Explain this" works only after result + answer-key release, never
  during an active exam, always with the disclaimer.
- **Notes summarization**: paste text, pick an authorized study material,
  or upload txt/md/pdf → summary, key points, flashcards, self-check MCQs.
  Extractive fallback in basic mode.
- **Study planner**: goal examination + target date + daily minutes +
  weak topics + syllabus subjects → day-by-day tasks
  (learn/practice/revise/test, weekly test day), check-off, progress %,
  regenerate, daily reminder notification (`planner:daily-reminders`,
  scheduled 07:00; needs a permanent host/cron in production).

Permissions: `ai.use` (student/teacher/reviewer/managers),
`ai.generate-questions` (teachers/managers), `ai.manage` (central admin),
`analytics.view` (existing).

## Limitations

- Full AI needs an API key; basic mode is rule-based/extractive.
- Live database/storage on Vercel is still ephemeral — connect Neon/MySQL
  + persistent storage before real users. Demo mode remains ON.
