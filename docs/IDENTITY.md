# Identity and Access Control (Phase 2)

Authentication, multi-role authorization (Spatie Laravel Permission),
organization-scoped permissions with strict isolation, teacher/institution
applications, login history, session management and audit logs.

## Roles (15) and permission matrix

A user may hold **multiple roles** simultaneously (e.g. Student + External
Teacher + Institution Staff). Seeded idempotently by `RolePermissionSeeder`
(canonical source: `app/Domain/Identity/PermissionMatrix.php`). Re-running
the seeder re-syncs system roles to this matrix; custom roles/permissions
created in the admin UI are untouched. No users are seeded.

| Role | Permissions |
|---|---|
| Super Admin | ALL (36) + Gate::before bypass |
| Admin | All except roles.manage, permissions.manage (34) |
| Academic Manager | `profile.manage`, `users.view`, `organizations.view`, `teacher-applications.review`, `institution-applications.review`, `examinations.view`, `examinations.manage`, `directory.view`, `directory.manage`, `directory.delete`, `questions.create`, `questions.review`, `courses.manage`, `content.manage`, `analytics.view` |
| Examination Manager | `profile.manage`, `users.view`, `examinations.view`, `examinations.manage`, `directory.view`, `directory.manage`, `directory.delete`, `questions.create`, `questions.review`, `analytics.view` |
| Question Reviewer | `profile.manage`, `examinations.view`, `directory.view`, `questions.review` |
| Internal Teacher | `profile.manage`, `examinations.view`, `questions.create`, `courses.manage` |
| External Teacher | `profile.manage`, `questions.create`, `courses.manage` |
| Assistant Teacher | `profile.manage`, `courses.manage` |
| Student | `profile.manage` |
| Institution Owner | `profile.manage`, `organizations.view`, `organizations.manage`, `analytics.view` |
| Institution Admin | `profile.manage`, `organizations.view`, `organizations.manage` |
| Institution Staff | `profile.manage`, `organizations.view` |
| Accountant | `profile.manage`, `users.view`, `organizations.view`, `finance.view`, `finance.manage` |
| Support Agent | `profile.manage`, `users.view`, `organizations.view`, `support.manage` |
| Content Editor | `profile.manage`, `directory.view`, `content.manage` (manages syllabus-content directory modules) |

Permission catalogue (36): `profile.manage`, `users.view/create/update/
suspend/assign-roles`, `roles.view/manage`, `permissions.view/manage`,
`teacher-applications.review`, `institution-applications.review`,
`organizations.view/manage`, `audit.view`, `directory.view/manage/delete`
(Phase 3 examination directory; see `docs/EXAMINATION-DIRECTORY.md`),
plus domain capability
placeholders — `examinations.view/manage`, `questions.view/create/update/delete/review/publish/import/export/assign-reviewer` (Phase 4 question bank; see `docs/QUESTION-BANK.md`),
`courses.manage`, `content.manage`, `finance.view/manage`,
`support.manage`, `analytics.view`, `marketplace.manage`. The domain
permissions exist now so later phases authorize against stable names;
their features are not built yet.

### Guardrails

- **Role/permission management is Super-Admin-only** (`roles.manage`,
  `permissions.manage`). Admin can view roles/permissions but not change them.
- **Only Super Admin may assign/remove Super Admin or Admin roles**, create
  users with them, or edit/suspend/activate Super Admin/Admin accounts.
- **Nobody can suspend themselves** — including Super Admin — and nobody
  can remove their own Super Admin role (lockout guards, enforced in
  controllers because Super Admin bypasses policies via `Gate::before`).
- System roles cannot be deleted/renamed; system permissions cannot be
  deleted; the Super Admin role always holds every permission.
- Public registration **always creates a Student only**, even if role
  fields are submitted. There is **no public Super Admin registration**.

## Super Admin bootstrap

```bash
# Interactive (hidden password prompt, min 12 chars mixed case/number/symbol)
php artisan app:create-super-admin

# From environment (SUPER_ADMIN_NAME / SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD)
php artisan app:create-super-admin --from-env
```

Idempotent: an existing user with that email is promoted and their
password reset — never duplicated. Ensures roles/permissions are seeded
first, marks email verified, reactivates the account, and writes an audit
log (`super-admin.created` / `super-admin.promoted`). Remove
`SUPER_ADMIN_PASSWORD` from the environment after bootstrapping.

## Authentication

- **Registration** (`/register`): name, email, optional Nepali mobile
  (normalized to `+977…`), password (min 8, mixed case, number), terms
  checkbox. Rate-limited. Creates Student, sends email verification.
- **Login/logout**: email + password, remember-me, 5-attempt lockout per
  email+IP, session regeneration. Suspended accounts are refused at login
  and logged out mid-session by `EnsureUserIsActive` middleware.
- **Email verification**: `MustVerifyEmail`, signed links, throttled
  resend. **Portal dashboards require a verified email**; profile and
  application pages remain reachable while verification is pending.
  Changing email resets verification and resends the link.
- **Mobile verification**: 6-digit OTP, stored hashed, 10-minute expiry,
  max 5 attempts, single-use, resend throttled; changing the number resets
  verification. Delivery via `MobileOtpService`: default `SMS_DRIVER=log`
  writes the code to the application log (**local development only**).
  Production must configure a real SMS gateway (`SMS_API_KEY`,
  `SMS_API_SECRET`, `SMS_SENDER_ID`) — the gateway integration is added
  when credentials are provided. **Codes are never returned over HTTP.**
- **Password reset**: Laravel broker, throttled, branded Inertia pages.
- **Profile** (`/profile`): name/email/mobile/avatar (public disk, image
  validated, old file deleted), change password (current password
  required; revokes other database sessions), active session list with
  per-session and bulk revoke (current session cannot be revoked there),
  paginated login history.
- **Login history**: every successful and failed attempt (user if known,
  email, IP, user agent, login/logout timestamps). Admins see a user's
  history on the user detail page.

## Portals and post-login routing

| Portal | Roles |
|---|---|
| `/admin` | Super Admin, Admin, Academic Manager, Examination Manager, Question Reviewer, Accountant, Support Agent, Content Editor |
| `/institution` | Institution Owner, Institution Admin, Institution Staff |
| `/teacher` | Internal Teacher, External Teacher, Assistant Teacher |
| `/student` | Student |

Guests are redirected to login; wrong role gets a branded 403. Inside
`/admin`, sections are permission-gated (users, applications,
organizations, roles, permissions, audit logs). Post-login redirect
priority: admin staff > institution > teacher > student > profile.
Shared Inertia props expose the user's roles, permissions and available
portals for the portal switcher/user menu.

## Applications

- **Teacher** (`/applications/teacher`): preferred type
  (internal/external), qualification, experience, subjects, bio, optional
  document on the **private** disk. One pending at a time; reapply after
  rejection. Approval (in a transaction) assigns Internal/External Teacher
  as chosen by the reviewer and creates/updates a verified
  `teacher_profiles` record. Rejection requires notes shown to applicant.
- **Institution** (`/applications/institution`): organization name, type
  (institution/consultancy), registration number, address/district,
  contact email/mobile, website, description, optional private document.
  Approval (in a transaction) creates the `organizations` record (unique
  slug, active), an owner membership, and assigns Institution Owner.

## Organization-scoped permissions and isolation

Tables: `organizations`, `organization_user` (membership_role
owner/admin/staff/teacher/student; status active/invited/suspended;
unique organization+user).

`User::hasOrganizationPermission($org, $permission)` is the isolation core:

1. Super Admin / central Admin: platform-oversight bypass (view/manage
   oversight; member management still belongs to the organization —
   central Admin cannot add/remove members, Super Admin can via Gate).
2. Everyone else **must be an active member of that exact organization** —
   membership in another organization grants nothing.
3. Within the organization, access comes from the membership-role
   capability map (owner/admin: view/update/members.manage; staff/
   teacher/student: view) or a matching global Spatie permission held by
   an active member.

`OrganizationPolicy` enforces view/update/manageMembers on every
organization route. Institution dashboard lists only own organizations;
teacher dashboard lists only own memberships. Member management bounds:
owners manage any membership; organization admins only
staff/teacher/student; owners cannot be removed or demoted through the UI;
nobody removes themselves. Suspended memberships grant no access. All of
this is covered by `OrganizationIsolationTest`, including a teacher of
institution A receiving 403 for institution B.

## Audit logs

`audit_logs` (actor, action, auditable type/id, old/new JSON values, IP,
user agent) written via `AuditLogger` for: role assignment changes, user
create/update/suspend/activate, role/permission create/update/delete,
teacher/institution application approval/rejection, organization member
add/update/remove, Super Admin bootstrap. Viewable at `/admin/audit-logs`
(`audit.view`). Passwords, tokens and OTP codes are never logged there.

## API

`/api/health` (public) and `/api/user` (Sanctum) returning id, name,
email, phone, verification flags, status, roles, permissions and portals.
Token-issuing auth endpoints for Flutter arrive with the API phase.

## Tables added in Phase 2

`users` extended (phone unique, phone_verified_at, avatar_path, status,
suspended_at, suspension_reason, last_login_at); new `organizations`,
`organization_user`, `teacher_profiles`, `teacher_applications`,
`institution_applications`, `login_histories`, `mobile_otps`,
`audit_logs`. All FKs/indexed, MySQL-compatible.
