# Phase 8 Report — Multi-Institution Management

Date: 2026-12-14. Status: implemented, tested, pushed to GitHub
`main`, live on Vercel (https://parikshyamantra.vercel.app).
Demo mode remains ON at the user's request.

## Delivered

- Institution profile/verification: extended organizations (logo,
  cover, description EN/NE, PAN/VAT, province, established BS year,
  verification status/at/by, is_public); owner/admin profile editing;
  central admin verify/reject/suspend (audited + notification);
  public profile `/institutions/{slug}` for verified+public only with
  no member data; application approval now verifies, seeds system
  roles, and assigns a Free trial.
- Institution roles: `organization_roles` with JSON org permissions
  (`OrgPermissions` registry), five system roles seeded/backfilled,
  custom role CRUD with escalation bounds, Owner role locked,
  `hasOrgPermission()` with documented central-admin bypass,
  slug-scoped portal routes, org switcher, student My Institutions.
- Invitations: hashed 7-day tokens, resend/revoke, existing account
  attaches (no duplicates), new email registers once, limits enforced
  at acceptance, rate limited.
- Students: list/search/group filter with score/progress/attendance,
  detail, add by email, remove membership only. Bulk CSV import
  (XLSX with zip extension): template, row report, existing attaches,
  new gets temporary password in one-time report +
  `must_change_password` enforcement, group auto-assign by code,
  duplicates skipped, subscription limit per row.
- Groups/batches: CRUD, code unique per org, multiple teachers with
  lead flag, group detail with courses/tests/performance.
- Teachers: list with groups/courses, add verified teacher, remove.
- Course assignment: org/group assignment enrolls current members
  (`source=organization`), auto-enrolls new members, unassign cancels
  org-sourced enrollments only; paid third-party blocked honestly.
- Institution tests: builder organization visibility for teachers and
  institution managers (org membership enforced in builder),
  assignments to org/group/student with notifications; attempt
  authorization requires membership + assignment coverage.
- Schedules: CRUD + notify + student schedules page.
- Attendance: sessions/records, bulk roster marking, teacher group
  restriction, student attendance + %.
- Analytics/reports: real org-scoped dashboard/analytics (group,
  weak topics, test averages, pass rate, progress) and BOM CSV
  exports (students/attendance/results/progress).
- Subscriptions/invoices: plans admin CRUD (Free 50/5, Starter
  200/20 NPR 9,999, Professional 1000/100 NPR 24,999), Free trial on
  verification, limit enforcement, upgrade → issued invoice → admin
  manual payment confirmation → active subscription, printable
  invoice, computed overdue.
- Global permissions +5 (`institutions.view/manage/verify`,
  `subscriptions.manage`, `invoices.manage`) = **65 permissions**,
  17 roles unchanged.
- Demo: Demo Institute verified/public, system roles, Demo Batch 1
  with demo student + demo teacher (lead), upcoming schedule, Free
  subscription; idempotent; demo logins unchanged.

## Verification

- `migrate:fresh --seed` (SQLite): 17 roles, 65 permissions,
  10 categories, 1 commission rule, 3 subscription plans, 0 users /
  0 organizations in seed data.
- Tests: 17 new institution tests (verification/public privacy,
  custom roles + escalation, invitations existing/new/expired/revoke
  no-duplicate, multi-institution same account, bulk import
  existing/new/duplicate/group/limit + forced password change, groups
  + multiple teachers, course assign/unassign/new member, org test
  assignment + attempt auth + cross-org, schedule notify, attendance
  %/isolation, analytics/exports scoped, subscription upgrade invoice
  → paid → active, invoice printable/overdue, cross-org matrix for
  all 14 modules + export + guest redirect, demo batch/schedule/
  subscription). Full suite green (see commit message / test run).
- `npm run build` succeeds; `database/vercel-seed.sql` regenerated
  and reload-verified; Phase 8 zip created.
- Live Vercel: home, login (demo panel), `/api/health`, guest
  institution redirect, and demo institution login reaching the
  dashboard with batch/schedule/subscription data verified.

## Known limitations

- Manual invoice payment only (no gateway); auto-renew is a flag, not
  a charge.
- Paid third-party course assignment blocked until payments/licensing.
- Invitation email delivery needs SMTP; link shown once to inviter,
  existing users also notified in-app.
- **Demo mode still ON**, including demo Super Admin with full power.
  Disable (`DEMO_ACCOUNTS_ENABLED=false` + redeploy) before real
  users/data.
- Vercel database remains temporary self-seeding SQLite (ephemeral,
  resets on cold start, per-instance) until Neon/Postgres or external
  MySQL + persistent storage are connected. Do not take real payments
  or registrations yet.
- MySQL/Redis not verified locally (SQLite only); migrations use
  portable schema operations.

## Exact next steps (awaiting user prompt)

1. Connect permanent database (Neon/Postgres or MySQL) + persistent
   storage, then disable demo mode.
2. Configure SMTP/SMS and payment gateway (eSewa/Khalti) for real
   invitations, OTP, and subscription checkout.
3. Next phase only when prompted (suggested: payments gateway +
   permanent DB, or institution depth such as fee collection).
