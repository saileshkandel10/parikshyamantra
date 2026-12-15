# Student API v1 (Flutter app)

Base URL: `https://parikshyamantra.vercel.app/api/v1`
(legacy `GET /api/health` and `GET /api/user` unchanged).

## Conventions

- Envelope: success `{ "data": ..., "meta": {...} }` (`meta` only for
  paginated lists: `current_page, last_page, per_page, total`;
  notifications add `unread_count`). Errors:
  `{ "message": "...", "errors": { "field": ["..."] } }` with 422 for
  validation, 401 invalid credentials / unauthenticated, 403
  suspended or locked paid content, 404 unknown slug/id.
- Auth: `Authorization: Bearer <token>` — stateless HMAC-signed mobile token (`pm1.…`; 30-day expiry with `remember:true`, otherwise a 1-day short session; survives ephemeral per-instance DB reseeds; Sanctum tokens still accepted as fallback). No server-side revocation until permanent DB/Redis: logout = client discards token. Everything except
  `auth/login`, `auth/register`, `auth/forgot-password`,
  `auth/verify-reset-code`, `auth/reset-password` and `/api/health` requires a token and
  an active (non-suspended) account. Suspended accounts get 403 on
  every request, even with a previously issued token.
- Rate limits: login/register 10/min, forgot-password 5/min,
  verify-otp/verify-reset-code/reset-password 10/min, resend-otp 3/min
  (plus a 60-second server cooldown), attempt start 30/min, general
  authenticated 120/min.
- Bilingual fields: `title`/`description` mirror English;
  `title_en`/`title_ne`, `description_en`/`description_ne` always
  present. `category` is `{id, name, name_en, name_ne, slug}` or null.
  `instructor`/`teacher` are display-name strings or null. Prices are
  numbers (NPR), `is_free` boolean. Pagination: `?page=&per_page=`
  (per_page max 50, default 15).
- **Email verification (Mobile Phase 2 OTP):** registration emails a
  6-digit OTP and does **not** auto-verify (`verification_required:true`).
  Codes are stored hashed only (`otp_codes`), expire in 10 minutes,
  allow max 5 attempts, resend invalidates the previous code and has a
  60-second cooldown. Unverified users may log in and use the API (web
  portals still require a verified email); the user object carries
  `email_verified` so the app can prompt. Password rule = web rule
  (`Password::defaults()`: min 8, mixed case, number).
- **Delivery limitations (honest):** OTP delivery is email-only via
  BrandedMail. Production SMTP is **not configured yet** (log mail
  driver), so codes cannot reach real users until `MAIL_*` SMTP
  credentials are set — with the log driver the mail body (including
  the code, as in any delivered email) lands in server logs. There is
  **no SMS OTP** (no SMS gateway credentials) and **no Google OAuth**
  sign-in yet. Profile photos go to the public disk `avatars/`; on
  Vercel that is ephemeral `/tmp` storage until persistent storage is
  connected. OTP rows live in the ephemeral per-instance SQLite DB on
  Vercel, so a code issued by one instance may not verify on another
  until a permanent database is connected (reset tokens are signed and
  stateless, so they survive reseeds).

## Auth

| Endpoint | Body | Response `data` |
|---|---|---|
| `POST /auth/login` | `{identifier (email or Nepali mobile) OR legacy email, password, device_name, remember?}` | `{token, token_type:"Bearer", expires_at, user}` — `remember:true` = 30-day token, otherwise 1-day. Bad credentials 401 with `errors.identifier`; suspended 403. |
| `POST /auth/register` | `{name, email, phone, password, password_confirmation, terms_accepted:true, device_name}` | 201 `{token, token_type, expires_at, user, verification_required:true}`; always a Student account; phone normalized to `+977…`, must be a valid Nepali mobile; duplicate email/phone and missing terms are 422 field errors. Sends the email-verification OTP. |
| `POST /auth/verify-otp` (auth) | `{code, purpose?: "email_verification"\|"password_reset"}` | `{message, email_verified, user}` (password_reset purpose also returns `reset_token, expires_in_seconds`). Wrong code 422 `errors.code`, expired 422 (expired message), attempts exceeded 429. |
| `POST /auth/resend-otp` (auth) | `{purpose?}` | `{message, expires_in_seconds:600, resend_after_seconds:60}`; within the 60s cooldown 429 with `retry_after_seconds`; already-verified email 422. |
| `POST /auth/forgot-password` | `{identifier}` or legacy `{email}` | Always 200 generic `{message}` whether or not the account exists (no enumeration); emails a `password_reset` OTP only when the account exists and is active. Throttled 5/min. |
| `POST /auth/verify-reset-code` | `{identifier, code}` | `{reset_token, expires_in_seconds:900}` — signed stateless token bound to the current password hash (single-use); wrong/expired code 422, attempts exceeded 429. |
| `POST /auth/reset-password` | `{identifier, reset_token, password, password_confirmation}` OR `{identifier, code, ...}` | `{message}`; invalid/expired token 422 `errors.reset_token`. |
| `POST /auth/logout` | — | `{logged_out:true}`; client discards the signed token (legacy Sanctum token revoked if present). |
| `GET /me` | — | user fields at top level of `data` plus `stats` and `unread_notifications`. |

`user`: `{id, name, email, phone, roles:[...], avatar_url,
email_verified, phone_verified, status, preferred_language,
email_verified_at, onboarding_completed, onboarding_step,
terms_accepted}`.

## Profile & onboarding (Mobile Phase 2, all auth)

| Endpoint | Body | Response `data` |
|---|---|---|
| `GET /profile` | — | user fields at top level plus `{user, profile, examination_goals:[categoryIds], preferences, onboarding_completed, onboarding_step}`. |
| `PUT /profile` | any of `{name, phone, date_of_birth, gender (male\|female\|other\|prefer_not_to_say), province, district, municipality, education_level, current_qualification, academic_background, institution_name, graduation_year, preferred_language (en\|ne\|hi), daily_study_target_minutes, preferred_subjects[], notification_preferences{}, preparation_level (beginner\|intermediate\|advanced), onboarding_step}` | Same payload as `GET /profile`. Phone must be a valid Nepali mobile, unique ignoring self. |
| `POST /profile/photo` | multipart `photo` (image jpg/png/webp, max 2MB) | `{avatar_url, user}`; stored on public disk `avatars/{userId}/` (ephemeral on Vercel). |
| `GET /examination-categories` | — | List of active top-level categories ordered by sort: `{id, name, name_en, name_ne, slug, icon}`. |
| `GET /student/examination-goals` | — | `{examination_goals:[categoryIds], goals:[category...], items:[{id, is_primary, target_date, category, examination:{id,slug,title,title_en,title_ne}|null}]}` — every goal row, primary first (Mobile Phase 4). |
| `POST /student/examination-goals` | `{category_ids:[...]}` | `{examination_goals:[ids], goals:[category...]}` — syncs category goals in `student_exam_goals` (examination-specific goals untouched); empty array clears. |
| `PUT /student/preferences` | `{preferred_language?, daily_study_target_minutes?, preferred_subjects?, notification_preferences?, preparation_level?}` | Preferences fields at top level plus `preferences:{...}`. |
| `GET /student/onboarding` | — | `{onboarding_completed, onboarding_step, profile, goals, examination_goals:[ids], preferences, user}`. |
| `POST /student/onboarding/complete` | — | Same payload as `GET /profile` with `onboarding_completed:true` (sets `onboarding_completed_at` once). |

`profile`: `{name, email, phone, avatar_url, date_of_birth, gender,
province, district, municipality, education_level,
current_qualification, academic_background, institution_name,
graduation_year, preferred_language, onboarding_step,
onboarding_completed, onboarding_completed_at}`.
`preferences`: `{preferred_language, daily_study_target_minutes,
preferred_subjects:[], notification_preferences:{},
preparation_level}`.

## Dashboard

`GET /dashboard` → `data: {user, stats:{enrolled_courses,
tests_attempted, average_score (null if none), learning_progress,
streak, completed_lessons, total_lessons},
continue_learning:[{course:{id,slug,title,title_en,title_ne,
thumbnail_url}, progress, next_lesson:{id,title,type,
duration_minutes}|null}], upcoming_tests:[test summary],
live_classes:[{id,title,starts_at,ends_at,teacher,course_title,
course_slug,status,is_live,is_enrolled}],
notices:[{id,slug,title,type,is_pinned,published_at}],
recommendations:[{type:"course"|"test"|"material", reason, item}],
unread_notifications}`.

Recommendations are goal-based (RecommendationService); with no goals
set they fall back to popular courses/tests with reason
"Popular on ParikshyaMantra". Live classes are upcoming/live classes
of published courses (meeting URLs are never exposed).

## Student dashboard (Mobile Phase 3)

`GET /student/dashboard` (auth) → one aggregate `data` payload for the
student home screen (the older `GET /dashboard` above is unchanged):

```json
{
  "student": {"name", "avatar_url", "goal_label", "preparation_level",
              "preferred_language", "onboarding_completed"},
  "preparation": {
    "goals": [{"id", "name", "name_ne", "slug", "progress_percent",
               "upcoming_exam": {"id","title","slug","exam_date","organization"} | null}],
    "next_action": {"type": "daily_quiz|continue_course|free_mock",
                    "label", "label_ne", "target_slug"} | null
  },
  "quick_stats": {"tests_attempted", "average_score_percent|null",
                  "accuracy_percent|null", "study_streak_days",
                  "learning_time_minutes"},
  "recommended_examinations": [{"id","slug","title",
    "category": {"id","name","name_ne"}, "organization", "description",
    "resources_count"}],                     // max 6
  "enrolled_courses": [{"slug","title","teacher_name","progress_percent",
                        "last_lesson_title","thumbnail_url"}],  // max 6
  "daily_quiz": {"available", "completed_today",
    "test": {"slug","title","question_count","duration_minutes",
             "difficulty","is_free"} | null},
  "current_affairs": [{"slug","title","category","published_at","excerpt"}], // max 5
  "upcoming_activities": [{"type": "live_class|mock_test|schedule",
                           "title","starts_at","target_slug"}],  // max 5
  "notifications": {"unread_count"},
  "popular_searches": ["..."],               // max 8 real names
  "section_errors": {"section": "message"}   // {} when all sections ok
}
```

Real data only — empty states are empty lists / nulls, nothing invented:

- **Goals** come from `student_exam_goals` (category goals, plus the
  category of examination-specific goals, deduped; primary first).
  `goal_label` is the primary goal's examination/category name.
  `progress_percent` = mean `percentage` of submitted/auto-submitted
  attempts on tests in that category (test `examination_category_id`
  match, or the test's examination belongs to the category); `0` when
  there are no such attempts.
- **Upcoming exam**: examinations have no status/`exam_date` columns
  ("published" = `is_active`), so this is the earliest future-dated
  signal in the goal category — a published visible test's `starts_at`,
  an applicable institution schedule's `starts_at` (via its test's
  examination), or the goal's own future `target_date`. `organization`
  is the examination's conducting body name (or the test/schedule
  organization), `exam_date` an ISO datetime, or `Y-m-d` for a goal
  target date. `null` when no future signal exists.
- **Next action** (rule-based): daily quiz available and not completed
  today → `daily_quiz`; else first enrolled course under 100% →
  `continue_course`; else latest available free mock/practice test →
  `free_mock`; else `null`.
- **Quick stats**: from submitted attempts / StudentAnalyticsService
  (average and accuracy are `null` with no data; streak = consecutive
  Asia/Kathmandu days with activity or a submitted attempt, ending
  today or yesterday). `learning_time_minutes` =
  `round((lesson_progress.watched_seconds + attempt_questions.time_spent_seconds
  over submitted attempts) / 60)`; when both are 0 it falls back to
  submitted-attempt wall-clock duration (each attempt capped at 4h).
- **Recommended examinations**: active examinations in the student's
  goal categories; when there are no goals (or no examinations in
  them), the latest active examinations. `resources_count` = publicly
  visible study materials + published tests linked by `examination_id`.
- **Enrolled courses**: active/completed enrollments in published
  courses. `progress_percent` = completed published lessons / total
  published lessons (stored enrollment progress when the course has no
  lessons). `last_lesson_title` = last completed lesson, else the next
  uncompleted lesson, else `null`.
- **Daily quiz**: latest available (inside its starts/ends window)
  published free test whose slug/title contains "daily" (or दैनिक),
  else the latest available free practice test, else
  `available:false, test:null`. `completed_today` = a submitted attempt
  on that test today (Asia/Kathmandu). `difficulty` = modal difficulty
  of the test's questions (tests have no difficulty column), `null`
  when the test has no questions. No questions/answers are included.
- **Current affairs**: latest 5 publicly visible articles of type
  `current_affairs`; `category` is the article-category name or `null`.
- **Upcoming activities**: future (`starts_at > now`) live classes of
  published courses, visible tests with a future `starts_at`, and
  scheduled institution `ExaminationSchedule`s for the student's active
  organizations (group schedules only for their groups) — merged,
  sorted by `starts_at`, max 5. `target_slug` is the course slug for
  live classes, the test slug for mock tests/schedules (`null` for a
  schedule without a linked test).
- **Popular searches**: real names only — goal category names, then
  active category, published course and active examination names,
  deduped, max 8.
- **Section isolation**: each top-level section is built independently;
  a failing section returns its empty-state default plus a
  `section_errors` entry (generic message, details logged server-side)
  while the rest of the payload still returns 200.

## Courses & lessons

- `GET /courses?q=&search=&category_id=&category=(id|slug)&examination_id=&free=1&page=` → summaries `{id, slug, title,
  title_en, title_ne, description, description_en, description_ne,
  instructor, price, compare_at_price, is_free, access_type, currency,
  lessons_count, duration_minutes, thumbnail_url, category, level,
  language_mode, certificate_enabled, is_enrolled, progress}`.
- `GET /courses/{slug}` → summary + `locked` (paid & not enrolled),
  `checkout_available:false` (no in-app checkout yet; `checkout_url`
  is the web cart when locked), `sections:[{id,title,title_en,
  title_ne,sort,lessons:[lesson row]}]`, `lessons:[lesson row]`,
  `is_enrolled`, `progress`. Lesson row: `{id,title,title_en,title_ne,
  type,lesson_type,duration_minutes,is_free_preview,sort,sort_order,
  section_id,is_completed,progress_status,accessible}`. **No lesson
  bodies/video/file URLs in detail, enrolled or not.**
- `GET /my-courses` → enrolled summaries (incl. `progress`) +
  `next_lesson`, `enrollment_status`, `enrolled_at`,
  `completed_lessons`, `total_lessons` (paginated).
- `POST /courses/{slug}/enroll` → free course (or `all_courses`
  subscription): 201 `{enrolled:true, already_enrolled:false,
  progress, course}`; already enrolled: 200 with
  `already_enrolled:true`. Paid without entitlement: 403
  `{message, enrolled:false, locked:true, price, currency,
  access_type, checkout_available:false, checkout_url}` (web cart;
  honestly no in-app checkout yet).
- `GET /lessons/{id}` → enrolled or free-preview only (else 403):
  `{id,title,title_en,title_ne,description,type,body_html,body_en,
  body_ne,video_url,embed_url,file_url,duration_minutes,
  is_free_preview,is_completed,progress_status,exam_test_id,
  course:{id,slug,title}}`. `file_url` is a signed URL expiring in
  15 minutes (null when no file). `body_html` = English body.
- `POST /lessons/{id}/complete` `{watched_seconds?}` → enrolled only:
  `{completed:true, lesson_id, progress}`.

## Tests & attempts

Test summary: `{id, slug, title, title_en, title_ne, description,
test_type, questions_count, duration_minutes, total_marks, price,
is_free, access_type, currency, category, attempts_count,
attempts_used, max_attempts, attempts_remaining, starts_at, ends_at,
is_available, has_access}`. `attempts_count`/`attempts_used` count
**this user's** attempts.

- `GET /tests?search=&type=&free=1&page=` — published tests visible to
  the student: platform tests **plus their organizations' tests**
  (assigned tests only when covered), same rule as the web portal.
- `GET /tests/{slug}` → summary + instruction fields for the pre-test
  screen: `instructions` (= English), `instructions_en/ne,
  passing_marks, passing_percentage, negative_marking_mode,
  negative_marks` (global value or null), `attempts_used,
  attempts_limit` (= `max_attempts`/`attempts_max`, null = unlimited),
  `attempts_remaining, is_available, available,
  availability:{is_available, starts_at, ends_at}, best_score,
  best_percentage` (released results only), `in_progress_attempt_id`.
  No questions or answers are ever included.
- `GET /student/attempts?status=&page=` (Mobile Phase 6) → own attempt
  history, newest first (paginated): `[{id, test:{id,slug,title,
  title_en,title_ne}, test_slug, test_title, attempt_number, status,
  result_released, score, percentage, total_marks, passed, started_at,
  submitted_at}]`. `score`/`percentage`/`passed` are null until the
  result is released.
- `POST /tests/{slug}/attempts` → start **or resume** (same attempt
  returned while in progress). Paid without grant / outside window /
  max attempts: 403 (`checkout_url` added for paid). Response `data`:
  `{attempt_id, id, status, test:{id,slug,title}, started_at,
  expires_at, server_time, duration_seconds (remaining), total_marks,
  questions:[{id, question_id, order, type, stem_en, stem_ne, marks,
  negative_marks, options:[{id, label_en, label_ne, image_url}],
  passage:{title_en,title_ne,body_en,body_ne}|null, match_lefts,
  match_rights, numeric_unit_en, numeric_unit_ne,
  images:[{url,alt_en,alt_ne}]}], answers:{qid:value}, marked:[qid]}`.
  Question `id` is the **attempt-question id** (the key used in
  `answers`/`marked`); option `id` is the stable snapshot option key.
  Image URLs are signed (30 min). **Correct flags, explanations and
  answer keys are never present.**
- `PUT /attempts/{id}/answers` `{answers:{qid:[option_ids]|value},
  marked:[qid], time_spent:{qid:seconds}}` — partial updates allowed;
  `marked` is the full marked list when present. Numerical answers are
  scalars, matching answers are `{left:right}` objects; empty
  array/null clears an answer. Invalid option → 422. Response:
  `{saved, attempt_id, server_time, expires_at, remaining_seconds,
  revisions, answers, marked}`. Server timer is authoritative; saves
  after expiry + 15s grace auto-submit and return 410.
- `POST /attempts/{id}/submit` `{idempotency_key?}` (or
  `Idempotency-Key` header) → idempotent. Released result:
  `{attempt_id, status, result_released:true, score, total_marks,
  percentage, correct, incorrect, unattempted, passed,
  subject_breakdown:[{subject, subject_en, subject_ne, subject_id,
  correct, incorrect, unattempted, total (question count),
  total_marks, obtained, accuracy}], rank, percentile,
  total_students, submitted_at}`. If the test holds results for manual
  release: `result_released:false`, score fields null, message set.
- `GET /attempts/{id}/result` → same result shape as submit, for
  re-opening a submitted attempt (own attempt only; other student
  403, unknown id 404). Not yet submitted: 409
  `{message, attempt_id, status, result_released:false}`.

## Materials, notices, articles

- `GET /materials?search=&free=1&page=` → `{id, slug, title,
  title_en, title_ne, description, access_level, price, is_free,
  category, file_type, material_type, download_count, can_download,
  has_file, file_size, mime_type, pages, language, published_at}`.
  Private file paths are never exposed.
- `GET /materials/{slug}` → summary + `examination`, `course`.
- `GET /materials/{id}/download-url` → authorized only:
  `{url, expires_at}` (signed, 15 min; external materials return their
  external URL with `expires_at:null`). Paid/locked: 403
  `{message, checkout_url?}`.
- `GET /notices?search=&type=&page=` → audience-targeted notices with
  `body_en/body_ne` included; `GET /notices/{slug}` detail.
- `GET /articles?type=blog|current_affairs&search=&page=` (default
  blog) → `{id, slug, type, title, title_en, title_ne, excerpt,
  cover_url, category, author, is_featured, affairs_date,
  published_at}`; `GET /articles/{slug}` adds `body_en/body_ne`.

## Notifications, analytics, search

- `GET /notifications?page=` → `[{id, type, title, body, url, data,
  is_read, read_at, created_at}]`, `meta.unread_count`.
- `POST /notifications/{id}/read`, `POST /notifications/read-all` →
  `{read:true, unread_count}`.
- `GET /analytics?days=7|30|90` (Mobile Phase 8 detailed; default all
  time) → original keys plus detailed breakdowns, all computed from
  real submitted attempts via StudentAnalyticsService (Phase 11):
  `{subject_accuracy:[{subject, subject_id, accuracy, attempted,
  correct, incorrect, unattempted, trend}], topic_accuracy:[{topic,
  topic_id, subject, subject_id, accuracy, attempted, correct,
  incorrect, severity, trend}], weak_topics:[{topic, topic_id, subject,
  accuracy, attempted}] (min 1 attempted, weakest first),
  difficulty_accuracy:[{difficulty, label, accuracy, attempted,
  correct, incorrect}], trend + score_trend:[{date, percentage, score,
  rolling_avg, test, attempt_id, submitted_at}], average_score,
  tests_attempted, overall_accuracy, learning_progress, streak,
  revision_due:[{topic_id, topic, subject, accuracy, attempted,
  last_attempted_at, days_overdue}], time_per_question:{avg_seconds,
  avg_correct_seconds, avg_incorrect_seconds, fastest_seconds,
  slowest_seconds, timed_questions, insight} (nulls when no timed
  questions), negative_marks_lost (= negative_mark_loss), improvement,
  consistency:{active_days_last_28, active_days_per_week,
  consistency_score, streak}, totals, range_days}`. Empty state is
  empty lists / nulls / 0 — nothing invented.
- `GET /search?q=` → grouped summaries (max 10 each; empty `q` → every
  group present and empty): `{categories, examinations, courses,
  subjects, teachers, materials, tests, articles, notices}`. The
  original `courses/tests/materials/notices` keys keep their shapes
  (backward compatible). New groups (Mobile Phase 3):
  `categories` = active examination categories `{id,name,name_en,
  name_ne,slug,icon}`; `examinations` = active examinations
  `{id,slug,title,name,name_ne,category:{id,name,name_ne},organization,
  description}`; `subjects` = active subjects `{id,name,name_en,
  name_ne,slug,code}`; `teachers` = **public + verified** teacher
  profiles only `{id,slug,name,subject,subjects:[],headline,
  avatar_url}` (matched by name, headline, subjects text or subject
  specialization; never email/phone/private data); `articles` =
  publicly visible articles (blog + current affairs) in the article
  summary shape. Matching is a substring `LIKE` on English/Nepali
  names/titles (plus slug/code where listed).

## Examinations & subjects (Mobile Phase 4, auth)

- `GET /examinations?category_id=&q=&page=` (`search` also accepted) →
  active examinations only, paginated: `[{id, slug, title, title_en,
  title_ne, name, name_en, name_ne, category, organization:{id, name,
  name_en, name_ne, slug}|null, description, description_en,
  resources_count, tests_count, materials_count, courses_count}]`.
  Counts are real linked records (published platform tests, publicly
  visible materials, published courses by `examination_id`);
  `resources_count` = tests + materials + courses.
- `GET /examinations/{slug}` → list row + `description_ne, mode, code,
  levels:[{id,name,name_en,name_ne,slug}], syllabus_versions,
  subjects, tests, materials, courses` (related lists max 10, same
  visibility rules as their own endpoints). Inactive/unknown slug 404.
  `syllabus_versions` = **published + active** versions only (current
  first): `[{id, title, title_en, title_ne, version_label, is_current,
  status, effective_from_bs, effective_from_ad, description_en/ne,
  level, subjects:[{id, name, name_en, name_ne, slug, code, full_marks,
  pass_marks, weightage, topics:[{id, name, name_en, name_ne, slug,
  items:[syllabus item]}], items:[syllabus item]}]}]`; a syllabus item
  is `{id, title, title_en, title_ne, description_en/ne, marks,
  subject_id, topic_id, subtopic_id, parent_id, sort_order}`. Items
  are grouped under their subject and topic; top-level `subjects` is
  the deduped union across published versions.
- `GET /subjects?category_id=&examination_id=&q=&page=` → active
  subjects, paginated: `[{id, name, name_en, name_ne, slug, code,
  description_en/ne, topics_count}]`. Subjects have no category column:
  `category_id` matches subjects attached to a published syllabus
  version of an active examination in that category.

## Bookmarks & CMS pages (Mobile Phase 7)

- `GET /bookmarks?type=material|course|article|test&page=` (auth) →
  own bookmarks, newest first: `[{id, type, bookmarkable_type,
  bookmarkable_id, slug, title, title_en, title_ne, available, item,
  created_at}]` where `item` is that type's usual summary shape (null
  with `available:false` if it was unpublished after bookmarking).
  Stored on the existing polymorphic `bookmarks` table
  (`study_material|course|article|exam_test` morph aliases).
- `POST /bookmarks` (auth) `{type, id}` or `{type, slug}` — **toggle**:
  creates (201 `{bookmarked:true, bookmark, type, bookmarkable_id}`)
  or removes when already bookmarked (200 `{bookmarked:false,
  bookmark:null, ...}`). Legacy types `study_material`/`exam_test` are
  accepted. Only content the student can see can be bookmarked
  (published course/material/article, visible test); otherwise 404.
  Missing id+slug or bad type: 422.
- `DELETE /bookmarks/{id}` (auth) → `{deleted:true, bookmarked:false,
  id}`; another student's bookmark is 404 (not leaked).
- `GET /pages/{slug}` (**public**, no token — terms/privacy are needed
  before login) → published CMS page only:
  `{id, slug, title, title_en, title_ne, body, body_en, body_ne,
  template, published_at, updated_at}`. Draft/expired/unknown: 404.
  `help` falls back to the seeded `faq` page when no `help` page
  exists (returned `slug` shows the real page).

## Orders & account deletion request (Mobile Phase 9, auth)

- `GET /student/orders?page=` → own orders only, read-only, newest
  first: `[{id, order_number, total, subtotal, discount, tax,
  currency, status, payment_method, paid_at, items:[{id, item_type,
  item_id, title, price, discount, tax, total, fulfillment_status}],
  invoice_id, invoice_number, invoice_url, created_at}]`. Legacy
  single-item orders (no `order_items` rows) get one synthesized item.
  `invoice_url` is the web invoice page (`/student/invoices/{id}`,
  needs a web session) or null when no invoice exists.
- `POST /student/delete-account-request` `{reason?}` (throttled
  5/min) → 201 `{id, status:"pending", reason, already_requested:false,
  account_deleted:false, message, created_at}`. This only **records**
  an audited request (`account_deletion_requests` row + `audit_logs`
  entry `account.deletion_requested`) for staff review — the account
  is **not** deleted or disabled. While one request is pending, a
  repeat call returns it with 200 `already_requested:true` instead of
  creating a duplicate.

## Android APK download (web)

Set `ANDROID_APK_URL` (optional `ANDROID_APK_VERSION`,
`ANDROID_APK_SIZE`) in the environment. When set, "Download Android
App (APK)" buttons appear below the login form, in the homepage app
section (replacing the waitlist form) and in the footer. When unset,
no button renders and the homepage keeps the waitlist. Shared Inertia
props: `androidApkUrl`, `androidApkVersion`, `androidApkSize`.
