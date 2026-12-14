# ParikshyaMantra — परीक्षा मन्त्र

Comprehensive online examination and learning management platform for
Nepal: government/Loksewa, banking, security, teaching, health, NGO/INGO,
private-sector, entrance, school and professional examinations.

Hybrid marketplace: platform-owned internal teachers, external verified
teachers, individual students, educational institutions/consultancies,
and centralized platform administration.

**Status: Phase 11 complete + PW-inspired homepage redesign live: https://parikshyamantra.vercel.app**
Registration, login, email/mobile verification, 17 roles / 78 permissions,
teacher/institution applications, organization isolation, admin dashboard
with real counts, database-driven examination directory, bilingual question
bank with approval workflow and immutable snapshots, complete examination
engine (test builder, server-authoritative timer/scoring, autosave/offline
queue, idempotent submission, rank/percentile, re-evaluation), a student
portal (exam goals, recommendations, courses/lessons/materials, bookmarks,
analytics, weak-topic analysis, certificates, notifications), and a
multi-teacher marketplace (internal/external/guest/assistant teachers,
academic reviewers, co-instructor teams, curriculum builder with
assignments/quizzes/live classes, course review workflow, commission
rules, immutable earnings ledger and payout requests), and
multi-institution management (verification, institution roles and
invitations, students with bulk import, groups/batches, teacher and
course assignment, institution tests and schedules, attendance,
analytics/exports, subscriptions and invoices — one account across
institutions), and centralized commerce (cart/checkout with coupons,
packages and subscriptions, manual bank/eSewa/Khalti proof verification,
eSewa/Khalti/Fonepay gateway adapters disabled until merchant
credentials, invoices, refunds, per-item commission ledger and revenue
reports), and content management & communication (shared editorial
workflow with revisions/scheduling, CMS pages, DB navigation menus,
homepage banners, blog + current affairs, targeted notices, private
study-resource library, SEO/sitemap, branded email, Sparrow/Aakash
SMS, notification preferences/dispatcher/broadcast), and analytics &
AI learning (student/teacher/institution/admin analytics with
time-per-question tracking and consistency heatmaps, OpenAI-compatible
AI layer with clearly-labeled basic mode, study assistant with
active-exam refusal, draft question generation requiring human review,
explanation drafts, notes summarization, personalized study planner).
See `docs/ANALYTICS-AI.md` and `docs/PHASE-11-REPORT.md`. The public
site was then redesigned (original branding, pw.live as structural
reference only): premium homepage with mega-menu header, exam-category
cards, popular courses, live classes, free mock tests, latest updates
and app waitlist, plus public `/courses`, `/mock-tests` and `/search`
catalogues. See `docs/HOMEPAGE.md`.

## Stack

- Laravel 12 · PHP 8.3 · MySQL 8 (production) / SQLite (local & tests)
- Vue 3 + Inertia.js + Tailwind CSS 4 + Ziggy
- Laravel Sanctum (Flutter-ready API) · Spatie Laravel Permission
- Redis for cache/queues/sessions when available (database drivers default)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # local SQLite; production uses MySQL
php artisan migrate --seed
php artisan app:create-super-admin   # first Super Admin (no public registration)
npm install
npm run build                    # or: npm run dev
php artisan storage:link
php artisan serve
```

Then open http://localhost:8000 — public home, `/about` and the public
examination directory at `/examinations`; register at
`/register` (Student account), apply as teacher/institution after login,
and use the role portals `/admin`, `/student`, `/teacher`, `/institution`.
API health check: `GET /api/health`.

## Deployment

Live on Vercel from GitHub `main` — see
[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Note the temporary
self-seeding SQLite fallback: data does not persist on Vercel until
a permanent database (Neon/MySQL) is connected.

## Tests

```bash
php artisan test
```

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — modular monolith, domains, routes, security rules
- [docs/ENVIRONMENT.md](docs/ENVIRONMENT.md) — every environment variable explained
- [docs/DATABASE-STRATEGY.md](docs/DATABASE-STRATEGY.md) — migration strategy and conventions
- [docs/IDENTITY.md](docs/IDENTITY.md) — roles/permissions matrix, organization isolation, bootstrap, OTP/SMS
- [docs/PHASE-1-REPORT.md](docs/PHASE-1-REPORT.md) — Phase 1 deliverables, verification, limitations
- [docs/PHASE-2-REPORT.md](docs/PHASE-2-REPORT.md) — Phase 2 deliverables, verification, limitations
- [docs/PHASE-3-REPORT.md](docs/PHASE-3-REPORT.md) — Phase 3 deliverables, verification, limitations
- [docs/QUESTION-BANK.md](docs/QUESTION-BANK.md) — question types, workflow, versioning/snapshot rule, import/export
- [docs/PHASE-4-REPORT.md](docs/PHASE-4-REPORT.md) — Phase 4 deliverables, verification, limitations
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) — GitHub + Vercel deployment, temporary database fallback, Super Admin bootstrap

Brand (homepage redesign, supersedes the earlier Aarem palette):
primary `#1557A6`, navy `#0B2545`, accent `#F59E0B`, background
`#F5F7FB`/white, Inter + Mukta/Noto Sans Devanagari, tagline
"Learn. Practice. Achieve." See `docs/HOMEPAGE.md`.
