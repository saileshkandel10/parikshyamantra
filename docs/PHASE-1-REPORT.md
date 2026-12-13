# Phase 1 Report — Project Foundation

Date: 2026-12-13 (Asia/Katmandu)

## Versions installed

- PHP 8.3.6 · Node v24.22.1 · npm 10.9.4
- Laravel Framework 12.77.0
- inertiajs/inertia-laravel 3.8.0 · @inertiajs/vue3 3.11.0 · Vue 3.5.47
- Tailwind CSS 4.3.5 (@tailwindcss/vite) · Vite 7.3.8 · @vitejs/plugin-vue 6.1.1
- laravel/sanctum 4.5.0 · spatie/laravel-permission 8.6.1 · tightenco/ziggy 2.7.0
- PHPUnit 11.5.58

Composer note: build machine PHP lacks bcmath/zip/intl/gd/pdo_mysql, so
composer ran with `--ignore-platform-req` for those extensions only
(documented in docs/ENVIRONMENT.md). No MySQL/Redis server locally.

## Completed

- Fresh Laravel 12 app at `parikshyamantra-app`, app name ParikshyaMantra,
  timezone Asia/Kathmandu, locale en (ne fallback noted).
- Vue 3 + Inertia + Tailwind 4 + Ziggy wired (`resources/js/app.js`,
  root Blade template with Inter + Noto Sans Devanagari, theme-color
  #5A4BDA). Inertia SSR intentionally not enabled (future option).
- Brand exactly as Aarem: CSS variables + Tailwind theme colours,
  Inter typography scale H1 38 / H2 32 / H3 18 / H4 16 / body 14–16
  with mobile clamp.
- Folder organization: `app/Domain/{Identity,Examination,QuestionBank,
  LMS,Marketplace,Institution,Finance,Content,Analytics}` each with a
  boundary README; `app/Http/{Controllers,Middleware,Requests}`,
  `app/Policies`, `app/Services`, `app/Support`;
  `resources/js/{Components,Layouts,Pages/{Public,Admin,Student,
  Teacher,Institution}}`.
- Layouts: PublicLayout (header/footer, mobile menu, flash alerts);
  Admin/Student/Teacher/Institution layouts sharing DashboardShell
  (desktop sidebar + mobile drawer, 44px tap targets). Sidebar links
  only to routes that exist — no disabled placeholder buttons.
- Pages: Public/Home (hero, exam coverage in prose only, audiences,
  how-it-works, honest foundation notice; no fake stats/testimonials),
  Public/About, Public/Error (403/404/419/429/500/503, branded, used
  when APP_DEBUG=false), four dashboard shells with honest empty states.
- Routes: `routes/{public,admin,student,teacher,institution}.php`
  loaded by `routes/web.php`, named `public.*`/`admin.*`/`student.*`/
  `teacher.*`/`institution.*`; `routes/api.php` with public
  `GET /api/health` and Sanctum `GET /api/user`.
- Shared components: AppLogo (inline SVG), AppButton
  (primary/accent/outline/ghost, sizes, loading/disabled), AppCard,
  AppInput (label/hint/error, aria), AppBadge, AppAlert, AppEmptyState,
  PageHeader, AppModal (Esc/backdrop close), AppPagination, AppTable,
  SidebarNav.
- Sanctum config + personal_access_tokens migration; Spatie Permission
  config + permission tables migration; User model uses HasApiTokens +
  HasRoles; role/permission middleware aliases registered. No roles or
  users seeded (Identity phase).
- HandleInertiaRequests shares app name/locale, null-safe auth user,
  flash messages.
- Config: `.env.example` documented + docs/ENVIRONMENT.md; daily logging;
  database cache/queue/session defaults with Redis documented; public +
  private file disks (private disk never web-served; local disk serving
  disabled); phpunit.xml SQLite :memory:, array cache/session, sync queue.
- Docs: docs/ARCHITECTURE.md, docs/ENVIRONMENT.md,
  docs/DATABASE-STRATEGY.md, README.md, this report.

## Verification (evidence)

- `php artisan migrate:fresh` on SQLite: all 5 migrations DONE
  (users/sessions, cache, jobs, permission tables, personal access tokens).
- `php artisan test`: **10 passed (75 assertions)** — homepage
  Public/Home + brand, About, 4 dashboard shells + components, named
  routes, 404, branded error page with debug off, `/api/health` JSON,
  `/api/user` 401 unauthenticated, plus framework example tests.
- `npm run build`: success — `public/build` present
  (CSS 30.06 kB, JS 303.40 kB, gzip 102.98 kB).
- `php artisan route:list`: 14 routes, area names correct.
- Served locally and curled: `/`, `/about`, `/admin`, `/student`,
  `/teacher`, `/institution`, `/api/health` → 200; unknown URL → 404;
  health JSON `{"status":"ok","app":"ParikshyaMantra",...}` with
  +05:45 timestamp; theme-color #5A4BDA in HTML; brand hexes present
  in built CSS.
- Responsive UI: layouts built mobile-first with drawer navigation and
  no fixed-width content; visual screenshot QA not performed in Phase 1.

## Known limitations

1. **Dashboard shells are unauthenticated** (auth is the Identity phase).
   They contain no data/actions, show a warning banner, and route files
   carry TODOs. Do not deploy publicly before Identity phase.
2. No MySQL/Redis locally: migrations/tests verified on SQLite only;
   run and verify on MySQL 8 at deployment. Queue/cache/session use
   database drivers until Redis is provisioned.
3. No Inertia SSR; public SEO relies on root-template meta for now.
4. No roles/permissions seeded, no users, no business logic — by design.

## Exact next steps

1. Phase 2 (Identity): registration/login, roles (super-admin, admin,
   teacher, student, institution), teacher verification state,
   organization model, protect dashboard route groups with auth + role
   middleware + Policies, seed roles only (no fake users), tests for
   authorization and cross-organization isolation.
2. Provision MySQL 8 + Redis on the deployment host; set production
   `.env` (APP_DEBUG=false), run migrations there, verify.
3. Decide domain/hosting before any public deployment.
