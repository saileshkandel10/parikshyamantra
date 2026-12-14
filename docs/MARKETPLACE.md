# Multi-Teacher LMS and Marketplace (Phase 7)

Hybrid teaching ecosystem: platform-owned, teacher-owned and
organization-owned courses taught by internal, external, guest and
assistant teachers, reviewed by academic reviewers / academic managers,
with a commission engine, an immutable earnings ledger and payout
requests.

## Teacher types

`teacher_profiles.teacher_type`: `internal`, `external`, `guest`,
`assistant`, `academic_reviewer` (17 roles total, 60 permissions).

- Applicants choose internal/external/guest/assistant on the teacher
  application. **Academic reviewer is appointed by admin only**
  (Admin → Teachers, type change syncs the matching role, audited).
- Approval creates a verified profile (`verification_status=verified`,
  slug, public by default) and assigns the matching role.
- Guest teachers use the teacher portal and create their own courses;
  like every teacher they cannot publish without review. Academic
  reviewers use the admin portal with course/question/test review
  permissions and no earnings/finance access.
- Profile: bilingual headline/bio, qualification, experience, intro
  video (YouTube/Vimeo allowlist), social links, public toggle, slug,
  and specializations (`teacher_specializations` → subjects and
  examination categories).
- Public profile `/teachers/{slug}`: verified + public only. Shows bio,
  specializations and published courses — never email, phone or
  financial data.

## Course ownership and team

- `courses.owner_type`: `platform` | `teacher` | `organization`, plus
  `owner_user_id`. Existing courses were migrated (teacher → teacher
  owned, no teacher → platform, published stayed published).
- `course_instructors`: role `owner` | `co_instructor` | `assistant`,
  `revenue_share_percent`, flags `can_edit`, `can_manage_students`,
  `can_grade`, `can_view_course_earnings`, status
  `invited` | `active` | `declined` | `removed`, unique per course+user.
- The owner invites existing **verified** teachers by email; the invitee
  accepts/declines (database notification). Assistant defaults:
  can grade + manage students, no edit, no aggregate course earnings.
- CoursePolicy: published courses are viewable; editing needs owner or
  an active instructor with `can_edit` (or central management);
  review/publish need the matching permission and are blocked for the
  owner; student progress needs owner/`can_manage_students`/`can_grade`;
  aggregate course earnings need owner or `can_view_course_earnings`.
  Individual ledger rows are only ever visible to their beneficiary
  (admin/accountant finance is the exception).

## Curriculum, assignments, quizzes, live classes, announcements

- `course_sections` (bilingual, reorderable, publishable) and lessons of
  type `video` | `text` | `pdf` (private file) | `assignment` | `quiz`
  (linked published exam test) | `live` (linked live class), each
  reorderable within its section, with free-preview support.
- Assignments: bilingual instructions, due date, max marks, file/text
  submission (private storage), resubmit before grading, grading queue
  for `can_grade` instructors, feedback + notification. Submission
  files are downloadable only by the student or a grader.
- Quiz lessons complete automatically when the student's linked exam
  attempt is submitted (progress sync on course/lesson view).
- Live classes: meeting URL is stored with an **encrypted cast** and is
  never present in student page payloads. Enrolled students join via a
  redirect endpoint only from 15 minutes before start until end
  (audited); recordings are enrolled-only after completion. Scheduling
  notifies enrolled students.
- Announcements notify enrolled students and appear on the course page.
- Teachers see per-course student progress (progress %, lessons,
  assignment average, quiz attempts, last activity), can manually
  enroll by email and cancel enrollments (audited).

## Course workflow

Draft → Submitted → Under Review → Approved → Published, with
reject / request-changes (comment required, stored in
`course_review_comments`) and resubmission. The owner can never approve
or publish their own course (Super Admin excepted). Submit and publish
enforce readiness: bilingual title, description, at least one published
section/lesson, active owner instructor (unless platform-owned), price
for paid courses, and instructor revenue shares summing to 100% for
paid non-platform courses. **Editing a published course keeps it
published** so enrolled students are not disrupted; unpublish/archive
are explicit owner/admin actions. All transitions are audited and
review outcomes notify the course team.

## Commission

`commission_rules` (scope `platform` | `course` | `teacher`, effective
dates, active flag). Resolution priority: **course-specific >
course-owner-teacher-specific > platform default**. Seeded platform
default: **30% platform / 70% teacher pool** (admin-editable in
Admin → Commission Rules).

Split formula (one documented formula, unit-tested):

1. Platform amount = round(gross × platform %, 2). Platform-owned
   courses with no instructors: 100% platform.
2. If the rule sets `assistant_share_percent` and the course has both
   assistants and owner/co-instructors, the assistant pool =
   round(gross × assistant %, 2), split among assistants by their
   revenue shares (equal split if all shares are zero). The remaining
   teacher pool (gross − platform − assistant pool) is split among
   owner/co-instructors by revenue share (equal if all zero).
3. Without an assistant pool, all active instructors share the teacher
   pool by revenue share; assistants are paid as
   `assistant_compensation`, others as `teacher_earning`.
4. Rounding to paisa (2dp); the last recipient in each distribution
   absorbs rounding and any final remainder goes to the platform, so
   platform + splits always sum exactly to the gross amount.

## Ledger, manual orders, refunds

`financial_transactions` is **immutable** (model guard throws on
update/delete; corrections are reversal/adjustment rows). Types:
`sale`, `platform_commission`, `teacher_earning`,
`assistant_compensation`, `payout`, `refund`, `adjustment`. Each row
carries gross/signed amount, currency NPR, beneficiary (null =
platform), course/order/payout links, a unique reference, the rule
snapshot and meta. Status pending → available is derived from
`available_at` (refund window, default 7 days,
`MARKETPLACE_REFUND_WINDOW_DAYS`) without mutating rows.

There is **no payment gateway yet**. Paid courses are sold through
**manual, admin/accountant-verified orders** (Admin → Finance): create
the order for a student email + course, optionally mark paid. Marking
paid is idempotent per order and, in one transaction, writes the sale +
platform commission + per-instructor earning rows and enrolls the
student. Refunding a paid order writes negative reversal rows and
cancels the enrollment. Do not market paid courses as self-service
checkout until a gateway phase lands.

## Earnings and payouts

Teacher earnings page shows only the teacher's own ledger rows,
per-course breakdown of their own share, and balances derived purely
from the ledger: pending (inside refund window), available (matured
earnings − paid payouts − reserved pending requests), paid out and
lifetime earnings. A co-instructor never sees another instructor's
rows or balances.

Payout requests (`payout_requests`): minimum **NPR 500**
(`MARKETPLACE_PAYOUT_MINIMUM`), total pending requests cannot exceed
the available balance (checked under a row lock), method
bank/eSewa/Khalti, account number stored with an **encrypted cast**
(key = `APP_KEY` — rotating `APP_KEY` makes stored account numbers and
meeting URLs unreadable) and displayed masked. Admin/accountant
approve, reject or mark paid; marking paid writes one negative payout
ledger row (idempotent) and notifies the teacher.

## Permissions added

`courses.review`, `courses.publish`, `live-classes.manage`,
`assignments.manage`, `assignments.grade`, `earnings.view`,
`payouts.request`, `payouts.manage`, `commission.manage`
(`finance.manage` already existed). 60 permissions total.

## Limitations

- Manual orders only — no checkout gateway, no automatic refunds to a
  payment method.
- Vercel still runs on ephemeral self-seeding SQLite: marketplace data
  created live (courses, orders, earnings, payouts) resets on cold
  start. Connect Neon/MySQL + persistent storage before real teachers,
  sales or payouts.
- SMTP/SMS remain log drivers, so notifications are in-app only.
- Payouts are recorded, not transferred; finance pays outside the
  system and marks paid.
