# Student Portal (Phase 6)

Complete student learning dashboard at `/student`, mobile-responsive
(sidebar on desktop, bottom navigation on phones). **Every number is
computed from real database records** — no hardcoded statistics.
Empty states are honest with a next action (set goals, browse tests).

## Scope decision

Courses/LMS-authoring/payments are future phases, but portal modules
must be real. Phase 6 therefore builds foundational tables plus the
student experience and **minimal** admin/teacher creation for courses,
lessons and materials, and certificate issuance, so data can exist:

- Free courses: student self-enrolls. Paid courses: price shown,
  locked (403) until the payments phase — same rule as paid tests.
- Admin/teacher can manually enroll a student by email (also paid).
- Orders are read-only for students and admin; no checkout/gateway yet.
- No full LMS authoring, marketplace or checkout in this phase.

## Dashboard

Welcome + goals summary, study streak, stat cards (enrolled courses,
upcoming exams, tests attempted, average score, learning progress,
streak), continue-learning with progress bars and next lesson,
upcoming goal-matched exams, goal-based recommendations with reason
labels, weak-topic teaser, recent activity timeline, notifications
preview with unread count.

Definitions (`StudentAnalyticsService`):

- **Average score** — mean percentage across submitted attempts.
- **Learning progress** — completed published lessons / total published
  lessons across active+completed enrollments.
- **Study streak** — consecutive Asia/Kathmandu calendar days with a
  learning activity or submitted attempt, ending today or yesterday.

## Modules

| Module | Route | Notes |
| --- | --- | --- |
| My profile | `/profile` | Phase 2 profile, linked |
| Exam directory | `/student/directory` | Categories/examinations, set-goal buttons, real test/course counts |
| My examinations | `/student/my-examinations` | Multiple goals (examination/category/level, primary, target date) |
| Practice tests | `/student/practice-tests` | `exam_tests.test_type = practice` |
| Mock tests | `/student/mock-tests` | `test_type` mock + examination |
| My courses | `/student/courses` | Enrolled + catalogue, enroll free / paid locked |
| Video lessons | `/student/courses/{id}/lessons/{id}` | YouTube/Vimeo embed allowlist only, mark complete, prev/next |
| Study materials | `/student/materials` | Private-disk files, download gated free/enrolled/paid |
| Bookmarks | `/student/bookmarks` | Tests, courses, materials, questions (morph) |
| Learning history | `/student/history` | Activity timeline + last-30-days streak calendar |
| Examination results | `/student/results` | Submitted attempts, released scores only |
| Performance analytics | `/student/analytics` | Score trend, subject + difficulty accuracy |
| Weak-topic analysis | `/student/weak-topics` | Topic accuracy (min 3 attempted), weakest first + practice/material recommendations |
| Certificates | `/student/certificates` | List + public verification `/certificates/verify/{code}` |
| Orders & payments | `/student/orders` | Read-only order history |
| Notifications | `/student/notifications` | Database notifications, mark read/all, unread badge |

## Exam goals & recommendations

`student_exam_goals` holds multiple goals per student (examination
and/or category, optional level and target date, one primary).
`RecommendationService` matches courses/tests/materials by goal
examination/category (primary goal ranks highest, bookmarked items get
a small boost), excludes enrolled courses and attempted tests, and
labels each item, e.g. “Matches your Loksewa goal”.

## Data model

New tables: `student_exam_goals`, `courses`, `course_lessons`,
`study_materials`, `enrollments`, `lesson_progress`, `bookmarks`,
`learning_activities`, `certificates`, `orders`, `notifications`;
plus `exam_tests.test_type` (practice/mock/examination, default mock)
and `attempt_questions.topic_id` (populated at attempt start from the
question snapshot mapping; weak-topic analysis also falls back to the
preserved snapshot).

Learning activities are recorded from real flows: goal set, course
enrolled, lesson started/completed, material downloaded, bookmarked,
test submitted.

Certificates auto-issue at 100% lesson completion when the course has
`certificate_enabled`; admins can also issue/revoke manually. Public
verification shows holder name, title, number, date and validity only.

Notifications (database channel): result released, new goal-matched
test published, certificate issued, re-evaluation resolved/rejected.

## Permissions

New: `courses.view`, `courses.manage`, `materials.view`,
`materials.manage`, `certificates.view`, `certificates.manage`,
`orders.view` (51 total). Teachers manage only their own
courses/lessons/materials; Academic/Examination Managers and central
admin manage all; students view published content and their own data.
Admin dashboard courses count and revenue (sum of paid orders) are now
real.

## Limitations

- No checkout/payment gateway: paid courses/tests/materials locked.
- Minimal LMS authoring only (no quizzes-in-course, drip, cohorts).
- Vercel database is still ephemeral self-seeding SQLite: goals,
  enrollments, attempts and uploads reset on cold start until
  Neon/MySQL is connected. Material files on the private disk do not
  persist on Vercel either.
- MySQL/Redis unverified locally (SQLite-verified).
