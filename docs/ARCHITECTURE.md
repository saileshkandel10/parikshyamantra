# ParikshyaMantra Architecture

## Overview

Modular monolith: one Laravel 12 application, domain boundaries in
`app/Domain/`, Inertia + Vue 3 frontend, Sanctum-secured API for the
future Flutter app. MySQL 8 in production; Redis for cache/queues/sessions
when available (database drivers by default).

```
Browser ── Inertia (Vue 3 + Tailwind 4) ──┐
                                          ├── Laravel 12 ── MySQL 8
Flutter (future) ── Sanctum API /api/v1 ──┘        ├── Redis (optional)
                                                   └── Queue workers
```

## Stack (Phase 1)

| Layer | Choice |
|---|---|
| Backend | Laravel 12 (PHP 8.3), modular monolith |
| Frontend | Vue 3 + Inertia.js 3, Tailwind CSS 4 (`@tailwindcss/vite`), Ziggy for named routes in Vue |
| API auth | Laravel Sanctum (bearer tokens for Flutter) |
| Authorization | Spatie Laravel Permission (roles/permissions) + Policies |
| Database | MySQL 8 production, SQLite local/tests |
| Cache/queue/session | Database drivers by default, Redis when available |
| SSR | Not enabled in Phase 1 (future option; public pages are Inertia-rendered, SEO meta in root Blade template) |

## Domain boundaries (`app/Domain/`)

`Identity`, `Examination`, `QuestionBank`, `LMS`, `Marketplace`,
`Institution`, `Finance`, `Content`, `Analytics` — each has a README
defining its boundary. Controllers stay thin: validate with Form
Requests, authorize with Policies/middleware, delegate to domain
services, wrap critical writes in transactions, dispatch queued jobs for
background work, write audit logs for sensitive actions.

Supporting folders: `app/Http/{Controllers,Middleware,Requests}`,
`app/Policies`, `app/Services` (cross-domain application services),
`app/Support` (small framework-level helpers).

## Frontend organization (`resources/js/`)

- `Components/` — shared UI library (AppButton, AppCard, AppInput,
  AppBadge, AppAlert, AppEmptyState, AppLogo, AppModal, AppPagination,
  AppTable, PageHeader, SidebarNav). Brand-styled, accessible, 44px tap targets.
- `Layouts/` — `PublicLayout`, plus `AdminLayout`, `StudentLayout`,
  `TeacherLayout`, `InstitutionLayout` sharing `DashboardShell`
  (desktop sidebar + mobile drawer).
- `Pages/{Public,Admin,Student,Teacher,Institution}/` — Inertia pages,
  resolved by name (`Public/Home`, `Admin/Dashboard`, …).

Brand (same as Aarem): primary `#5A4BDA`, primary-dark `#4437B8`,
primary-light `#D2CCFF`, secondary `#2E6ACC`, accent `#FF6D0A`,
background `#FFFFFF`, surface `#F8F9FC`, heading `#1B2124`, text
`#64748B`, border `#EAECEF`. Inter everywhere (H1 38 / H2 32 / H3 18 /
H4 16 / body 14–16, mobile clamp), Noto Sans Devanagari for Nepali.

## Route organization

| File | Prefix | Names | Audience |
|---|---|---|---|
| `routes/public.php` | `/` | `public.*` | Public SEO pages |
| `routes/admin.php` | `/admin` | `admin.*` | Central administration |
| `routes/student.php` | `/student` | `student.*` | Students |
| `routes/teacher.php` | `/teacher` | `teacher.*` | Internal + external verified teachers |
| `routes/institution.php` | `/institution` | `institution.*` | Institutions & consultancies |
| `routes/api.php` | `/api` | `api.*` | Sanctum API (`/api/health`, `/api/user`; business endpoints versioned under `/api/v1` later) |

`routes/web.php` only loads the area files. Spatie `role`, `permission`
and `role_or_permission` middleware aliases are registered in
`bootstrap/app.php`.

**Phase 2:** all portals are protected by `auth` + `verified` + Spatie
role middleware, with Policies (`UserPolicy`, `OrganizationPolicy`,
application policies) authorizing individual resources and
organization-scoped permissions isolating institution data. See
`docs/IDENTITY.md`. `routes/auth.php` carries authentication, profile
and application routes.

## Request flow & shared data

`HandleInertiaRequests` shares `app.name`, `app.locale`, null-safe
`auth.user` (id/name/email/phone/avatar, verification flags, roles,
permissions, available portals) and flash messages with every page. Errors (403/404/419/429/500/503) render the branded
`Public/Error` Inertia page when `APP_DEBUG=false`; API errors stay JSON.

## Security rules (from master brief)

- Never expose correct answers during active examinations.
- Never modify historical results when a question is edited (snapshots/versions).
- Organization data isolated via `organization_id` scoping + Policies.
- Central admin controls publication and financial rules.
- Form Requests validate, Policies authorize, transactions protect
  critical writes, audit logs record sensitive actions.
- Private files live on the `private` disk, served only via authorized
  controllers. No fake data, no nonfunctional buttons.

## Testing

PHPUnit with SQLite `:memory:`, array cache/session, sync queue
(`phpunit.xml`). `tests/Feature/FoundationTest.php` covers public pages
and guest portal redirects; `tests/Feature/Identity/` covers auth flows,
the full role×portal matrix, admin guardrails, applications,
organization isolation and the Super Admin bootstrap command.

**Phase 3:** admin dashboard with real, permission-gated counts and the
examination directory — 10 database-driven modules (categories tree, exam
organizations, examinations, levels/positions, syllabus versions, subjects,
topics, subtopics, syllabus items, references) behind one
`DirectoryPolicy` (`directory.view/manage/delete`, Content Editor scoped via
`content.manage`), generic CRUD driven by
`app/Domain/Examination/DirectoryModules.php`, and a public SEO directory
(`/examinations`) showing active records and published+current syllabi only.
Only illustrative categories are seeded; no official syllabi are invented.
See `docs/EXAMINATION-DIRECTORY.md`.
