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
