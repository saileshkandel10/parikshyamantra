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
- Auth: `Authorization: Bearer <token>` — stateless HMAC-signed mobile token (`pm1.…`, 30-day expiry; survives ephemeral per-instance DB reseeds; Sanctum tokens still accepted as fallback). No server-side revocation until permanent DB/Redis: logout = client discards token. Everything except
  `auth/login`, `auth/register`, `auth/forgot-password` and `/api/health` requires a token and
  an active (non-suspended) account. Suspended accounts get 403 on
  every request, even with a previously issued token.
- Rate limits: login/register 10/min, forgot-password 5/min, attempt start 30/min, general
  authenticated 120/min.
- Bilingual fields: `title`/`description` mirror English;
  `title_en`/`title_ne`, `description_en`/`description_ne` always
  present. `category` is `{id, name, name_en, name_ne, slug}` or null.
  `instructor`/`teacher` are display-name strings or null. Prices are
  numbers (NPR), `is_free` boolean. Pagination: `?page=&per_page=`
  (per_page max 50, default 15).
- **Email verification:** registration sends the verification email
  exactly like the web flow and does **not** auto-verify. Unverified
  users may log in and use the API (web portals still require a
  verified email); the user object carries `email_verified` so the app
  can prompt. Password rule = web rule (min 8, mixed case, number).

## Auth

| Endpoint | Body | Response `data` |
|---|---|---|
| `POST /auth/login` | `{email, password, device_name}` | `{token, token_type:"Bearer", user}` — invalid credentials 401, suspended 403.  |
| `POST /auth/register` | `{name, email, password, password_confirmation, phone?, device_name?}` | 201 `{token, token_type, user}`; always a Student account; phone normalized to `+977…` and must be a valid Nepali mobile. |
| `POST /auth/forgot-password` | `{email}` | Always 200 `{message}` with the same generic text whether or not the email is registered (no account enumeration); sends the standard web password-reset link via the existing broker when the account exists. Throttled 5/min. Reset completes on the web reset page. |
| `POST /auth/logout` | — | `{logged_out:true}`; client discards the signed token (legacy Sanctum token revoked if present). |
| `GET /me` | — | user fields at top level of `data` (`id,name,email,phone,roles,avatar_url,email_verified,phone_verified,status`) plus `stats` and `unread_notifications`. |

`user`: `{id, name, email, phone, roles:[...], avatar_url,
email_verified, phone_verified, status}`.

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

## Courses & lessons

- `GET /courses?search=&free=1&page=` → summaries `{id, slug, title,
  title_en, title_ne, description, description_en, description_ne,
  instructor, price, compare_at_price, is_free, access_type, currency,
  lessons_count, duration_minutes, thumbnail_url, category, level,
  language_mode, certificate_enabled, is_enrolled, progress}`.
- `GET /courses/{slug}` → summary + `sections:[{id,title,title_en,
  title_ne,sort,lessons:[lesson row]}]`, `lessons:[lesson row]`,
  `is_enrolled`, `progress`. Lesson row: `{id,title,title_en,title_ne,
  type,lesson_type,duration_minutes,is_free_preview,sort,sort_order,
  section_id,is_completed,progress_status,accessible}`. **No lesson
  bodies/video/file URLs in detail, enrolled or not.**
- `GET /my-courses` → enrolled summaries + `next_lesson`,
  `enrollment_status`, `enrolled_at` (paginated).
- `POST /courses/{slug}/enroll` → free course (or `all_courses`
  subscription): 201 `{enrolled:true, already_enrolled:false,
  progress, course}`; already enrolled: 200 with
  `already_enrolled:true`. Paid without entitlement: 403
  `{message, checkout_url}` (web cart; no in-app checkout in v1).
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
- `GET /tests/{slug}` → summary + `instructions_en/ne, passing_marks,
  passing_percentage, attempts_max, best_score, best_percentage`
  (released results only), `in_progress_attempt_id`.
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
- `GET /analytics` → `{subject_accuracy:[{subject, subject_id,
  accuracy, attempted, correct, incorrect}], weak_topics:[{topic,
  topic_id, subject, accuracy, attempted}] (min 1 attempted, weakest
  first), trend:[{date, percentage, score, test, attempt_id,
  submitted_at}], average_score, tests_attempted, overall_accuracy,
  learning_progress, streak}`.
- `GET /search?q=` → `{courses:[], tests:[], materials:[],
  notices:[]}` summaries (max 10 each; empty `q` → empty groups).

## Android APK download (web)

Set `ANDROID_APK_URL` (optional `ANDROID_APK_VERSION`,
`ANDROID_APK_SIZE`) in the environment. When set, "Download Android
App (APK)" buttons appear below the login form, in the homepage app
section (replacing the waitlist form) and in the footer. When unset,
no button renders and the homepage keeps the waitlist. Shared Inertia
props: `androidApkUrl`, `androidApkVersion`, `androidApkSize`.
