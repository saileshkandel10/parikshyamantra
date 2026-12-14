# Multi-Institution Management (Phase 8)

Organization-based education management with strict organization-level
authorization. **One user account across institutions** — memberships
attach to the existing account; users are never duplicated per
institution. A student may belong to many institutions, and an
institution may assign many teachers to groups and courses.

## Registration, verification, profile

- Registration uses the existing institution application flow
  (`/applications/institution`); the applicant sees its status there.
- Admin approval creates the organization, owner membership,
  Institution Owner role, the five system roles, and a Free trial
  subscription (30 days), marks it `verified` + public, and notifies
  the applicant.
- Central admin (`institutions.verify`) can verify / reject / suspend
  at `/admin/institutions` (audited, owner notified). Suspension also
  sets organization status to suspended.
- Profile fields: logo, cover, description EN/NE, type, registration
  number, PAN/VAT, address/district/province, email/phone/website,
  established year (BS), `is_public`. Owner/admin edit at
  `/institution/{slug}/profile`.
- Public profile `/institutions/{slug}`: verified + public + active
  only. Shows name, description, district, published org course/test
  counts and course list. **No member, subscription, or invoice data.**

## Institution roles and permissions

`organization_roles` (organization_id, name, slug, permissions JSON,
is_system) is seeded per organization on creation/verification and
backfilled for existing/demo organizations:

| Role | Access |
| --- | --- |
| Owner | All org permissions (cannot be edited) |
| Admin | All except delete organization / transfer ownership |
| Teacher | Students/groups/teachers/courses/tests view, tests.assign, schedules.view, attendance view+mark, analytics.view |
| Staff | Students view/manage/import, groups view/manage, schedules view/manage, attendance view+mark, reports.view |
| Student | Profile/schedules view, self only |

Permission keys live in `App\Domain\Institution\OrgPermissions`:
profile.view/manage/delete/transfer, members.view/manage,
roles.manage, students.view/manage/import, groups.view/manage,
teachers.view/assign, courses.view/assign, tests.view/manage/assign,
schedules.view/manage, attendance.view/mark, analytics.view,
reports.view/export, subscription.view, invoices.view/pay, self.view.

- `organization_user.organization_role_id` links the role;
  `membership_role` (owner/admin/staff/teacher/student) is kept for
  compatibility and synced for system roles. Custom roles keep the
  member's existing type.
- Owner/admin custom-role CRUD. Nobody can grant permissions they do
  not hold themselves (owner and central admin excepted). System roles
  cannot be deleted; the Owner role cannot be edited.
- `User::hasOrgPermission($org, $key)` is the check. **Central Super
  Admin/Admin bypass** for platform oversight (documented). Everyone
  else must be an active member of that exact organization.
- Every institution route is `/institution/{organization:slug}/...`
  and checks membership + permission; child records (groups,
  students, assignments, schedules, attendance, invoices) are scoped
  to the organization, so cross-org ids return 403/404.
- The institution layout shows an organization switcher for
  multi-org users. Students see **My Institutions** in their portal.

Global permissions added: `institutions.view/manage/verify`,
`subscriptions.manage`, `invoices.manage` (65 total). Institution
Owner/Admin also hold `tests.create/update/delete` +
`questions.create/update` so they can build organization tests in the
shared builder; the builder rejects an organization the user does not
belong to.

## Invitations

`organization_invitations` stores a SHA-256 token hash, role, expiry
(7 days), and status. Invite staff/teacher/student/admin by email
from Members & roles (rate limited). The accept link is shown once to
the inviter (SMTP is a log driver until configured); existing users
also receive a database notification.

- Existing account: sign in with the invited email and accept —
  membership attaches to the same account.
- New email: register once from the link (email treated as verified,
  proven by token) and gain membership + global role (Student, or
  Institution Admin/Staff). Teacher invitations do not bypass teacher
  verification: the global teacher role still comes from the verified
  teacher profile flow.
- Resend regenerates the token; revoke and expiry block acceptance.
  Subscription limits are enforced at acceptance.

## Students and bulk import

- Student list: search, group filter, average score, course progress,
  attendance %, groups. Detail page: groups, institution enrollments,
  org test results, attendance. Remove deletes the membership only.
- Add existing student by email (account reused).
- Bulk import CSV (XLSX when the PHP zip extension is available) with
  template `name,email,phone,group_code`:
  - existing email → membership only (+ group by code);
  - new email → Student account, email unverified, temporary password
    in the one-time downloadable report, `must_change_password` set —
    the student is redirected to change it before using the portal;
  - duplicates in file/org skipped, unknown group code = row error,
    subscription student limit enforced per row with a clear message;
  - row report shown on the Students page. Temporary passwords are
    never stored in the database, logs, or audit trail.

## Groups / batches and teachers

`student_groups` (name EN/NE, code unique per organization,
examination/category, dates, status), `group_students`,
`group_teachers` (multiple teachers, lead flag). Group detail shows
students, teachers, assigned courses/tests, average score, attendance.
Teachers list shows verified status, groups, institution courses; add
existing verified teachers by email or invite. Removing a teacher
removes membership and group assignments.

## Course assignment

`organization_course_assignments` assigns a published course to the
whole institution or one group. Current student members are enrolled
with `enrollments.source = organization` + `organization_id`; new
org/group members are auto-enrolled on join. Unassign cancels only
organization-sourced enrollments not covered by another assignment.

Paid third-party courses are blocked with an honest message until
payments/licensing exist; free platform courses and the institution's
own courses can be assigned.

## Institution tests and schedules

- Create tests in the existing builder with visibility
  **Organization** + your institution (teachers and institution
  managers). `test_assignments` assign to the whole institution, a
  group, or one student, with optional due date; students are
  notified.
- Attempt authorization: organization tests require active membership;
  if assignments exist, the student must be covered (org-wide, group,
  or direct). Unassigned members and other organizations are blocked
  in both the test list/detail and attempt start. Platform tests stay
  open; assignment there is notification/due-date only.
- `examination_schedules` CRUD (group, linked test, venue, online/
  offline, instructions, status); group students are notified.
  Students see schedules under My Institutions → Schedules.

## Attendance

`attendance_sessions` + `attendance_records` (present/absent/late/
excused, remarks, unique per session+student). Bulk roster marking by
group, edit support, teacher marking restricted to assigned groups
(unless they also manage groups), student own attendance + %.
Attendance percent counts present + late.

## Analytics and reports

Dashboard: students/teachers/groups/courses/tests, attendance % (30
days), average score, upcoming schedules, subscription, pending
invoices. Analytics: by group, weak topics (org-scoped from
attempt_questions, minimum 3 answers), by test, pass rate, course
progress. CSV exports (students, attendance, results, progress) are
permission-gated (`reports.export`), org-scoped, UTF-8 BOM for
Nepali/Excel, and audited.

## Subscriptions and invoices

`subscription_plans` (admin CRUD) seeded illustrative and
configurable: **Free** NPR 0 (50 students / 5 teachers), **Starter**
NPR 9,999/year (200/20), **Professional** NPR 24,999/year (1000/100).
Verification assigns a Free trial for 30 days. Student/teacher limits
are enforced when adding, importing, or accepting invitations, with an
upgrade message.

Upgrade request issues an `institution_invoices` record; the platform
admin confirms manual payment (method + reference) at
`/admin/institution-invoices`, which activates the plan subscription
and notifies the owner. Institutions view invoices and a printable
invoice page. Overdue is computed from issued + past due date. **No
payment gateway yet** — manual confirmation only.

## Demo mode

Demo Institute is verified/public with system roles, **Demo Batch 1**
(`DEMO-BATCH-1`) containing the demo student and demo internal teacher
(lead), an upcoming demo schedule, and a Free subscription. Demo
logins are unchanged. **Demo mode remains ON** at the user's request,
including the demo Super Admin — set `DEMO_ACCOUNTS_ENABLED=false`
and redeploy before real users/data.

## Limitations

- Manual invoice payment only; no gateway, no auto-renew charging.
- Paid third-party course assignment blocked until licensing.
- Invitation emails depend on SMTP; until configured, the inviter
  shares the one-time link and existing users get a notification.
- On Vercel the temporary SQLite database is ephemeral (resets on
  cold start) until Neon/Postgres or external MySQL + persistent
  storage are connected. Logo/cover uploads need persistent storage.
