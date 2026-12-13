# Phase 2 Report — Identity and Access Control

Date: 2026-12-13 (Asia/Katmandu)

## Completed

- **15 roles** (Super Admin, Admin, Academic Manager, Examination Manager,
  Question Reviewer, Internal Teacher, External Teacher, Assistant
  Teacher, Student, Institution Owner, Institution Admin, Institution
  Staff, Accountant, Support Agent, Content Editor) + **26 permissions**
  seeded idempotently by `RolePermissionSeeder` (canonical matrix in
  `app/Domain/Identity/PermissionMatrix.php`, documented in
  `docs/IDENTITY.md`). Multi-role users supported. No fake users seeded.
- **Super Admin bootstrap**: `php artisan app:create-super-admin`
  (interactive hidden password, `--from-env`, or options), strong-password
  validation, idempotent promote-or-create, audit-logged. No public Super
  Admin registration route (tested).
- **Auth**: registration (Student only, Nepali mobile normalization, terms,
  rate-limited), login/logout (remember-me, lockout, session regeneration),
  email verification (signed links; portals require verified email,
  profile/applications reachable while pending), mobile OTP (hashed,
  10-min expiry, 5 attempts, single-use, log SMS driver locally, never
  returned over HTTP), password reset broker flow.
- **Profile**: edit name/email/mobile/avatar (email/mobile change resets
  verification), change password (revokes other sessions), active session
  list + revoke one/others, paginated login history (success + failure).
- **User status**: active/suspended with reason; suspended users refused
  at login and logged out mid-session (`EnsureUserIsActive`); suspension
  kills database sessions.
- **Applications**: teacher (internal/external, private document, one
  pending, approval assigns role + verified teacher profile, rejection
  with notes, reapply) and institution (approval creates organization +
  owner membership + Institution Owner role) — transactional, audited.
- **Organization isolation**: `organizations` + `organization_user`
  memberships; `hasOrganizationPermission()` + `OrganizationPolicy`;
  member management bounded by membership role (admins cannot create
  owners/admins; owners cannot be removed); central Admin oversight
  without member management; suspended memberships grant nothing.
- **Portals**: `/admin` (8 staff roles, permission-gated sections),
  `/institution`, `/teacher`, `/student` — guests redirected to login,
  wrong role 403, post-login redirect priority admin > institution >
  teacher > student > profile, portal switcher + user menu in layouts,
  public header Login/Register vs Dashboard/Logout.
- **Admin UI**: users (search/role/status filters, create, detail with
  roles/suspend/activate/login history), roles (create/edit permissions/
  delete custom; system roles protected; Super Admin role locked),
  permissions (create/delete custom), teacher + institution application
  queues with review, organizations oversight list, audit log viewer.
  Guardrails: role/permission management Super-Admin-only; Admin cannot
  assign Super Admin/Admin, edit/suspend privileged accounts, or suspend
  self (binds Super Admin too); own Super Admin role cannot be removed.
- **Policies/Form Requests** on every write; **audit logs** for role
  changes, suspension/activation, application decisions, membership
  changes, bootstrap, role/permission changes.
- **API**: `/api/user` now returns roles, permissions, portals,
  verification flags (Sanctum). No token-issuing endpoints yet.
- **Docs**: `docs/IDENTITY.md`, updated `docs/ENVIRONMENT.md`,
  `docs/ARCHITECTURE.md`, `README.md`; `.env.example` gained
  `SUPER_ADMIN_*` and `SMS_*` keys.

## Tables

`users` extended (phone, phone_verified_at, avatar_path, status,
suspended_at, suspension_reason, last_login_at); new `organizations`,
`organization_user`, `teacher_profiles`, `teacher_applications`,
`institution_applications`, `login_histories`, `mobile_otps`,
`audit_logs` — FKs and indexes throughout, MySQL-compatible.

## Verification (evidence)

- `php artisan migrate:fresh --seed` on SQLite: all migrations DONE,
  15 roles / 26 permissions seeded, seeder re-run idempotent (tested).
- `php artisan test`: **53 passed (457 assertions)** — Phase 1 foundation
  (updated for protected portals) + Identity suites: AuthTest (13),
  PortalAccessTest (7, incl. full 15-role × 4-portal matrix),
  AdminManagementTest (8), ApplicationsTest (4),
  OrganizationIsolationTest (6), SuperAdminCommandTest (4).
- `npm run build`: success (CSS 52.64 kB, JS 417.42 kB / gzip 126.67 kB).
- `php artisan route:list`: 63 routes.
- Served locally and checked: guest `/`, `/about`, `/login`, `/register`,
  `/forgot-password`, `/api/health` → 200; guest `/admin`, `/student`,
  `/teacher`, `/institution`, `/profile` → 302 to `/login`; local Super
  Admin login → 302 `/admin`; authenticated `/admin`, `/admin/users`,
  `/admin/roles`, `/admin/permissions`, `/admin/audit-logs`, `/profile`
  → 200; Super Admin on `/student` → 403 (role-specific portals).
- Responsive UI: layouts/components reuse the Phase 1 mobile-first shell
  (drawer, 44px targets, overflow-x tables); no visual screenshot QA.

## Known limitations

1. **SMS gateway not connected** — OTP delivery uses the log driver
   locally; production needs a real gateway + credentials (config ready).
2. **Email needs SMTP in production** — locally mail is logged; without
   SMTP, verification/reset emails will not arrive.
3. **MySQL/Redis unverified locally** (no server on build machine) —
   migrations/tests verified on SQLite; verify on MySQL 8 at deployment.
4. No API token-issuing endpoints yet (Flutter auth in the API phase);
   no Inertia SSR; avatar upload untested locally (no GD/fileinfo).
5. Local Super Admin exists only in the local SQLite database with a
   generated password — change it / re-bootstrap on any real deployment.

## Exact next steps

1. Phase 3 per user prompt (suggested: examination categories/subjects
   foundation — database-driven, central-admin controlled).
2. Before public deployment: MySQL 8 + Redis + SMTP + SMS gateway,
   production `.env` (APP_DEBUG=false, remove SUPER_ADMIN_PASSWORD),
   run migrations + seeder + bootstrap command on the server.
