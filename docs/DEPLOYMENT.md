# Deployment — GitHub + Vercel

- **GitHub:** https://github.com/saileshkandel10/parikshyamantra (branch `main`)
- **Vercel project:** `parikshyamantra` (team `saileshkandel10`, region `bom1` Mumbai)
- **Production URL:** https://parikshyamantra.vercel.app

The app runs on Vercel through the community `vercel-php` runtime
(`vercel.json` + `api/index.php`). Frontend assets are prebuilt in
`public/build` and committed to Git, so Vercel does not run Node.
Every push to `main` triggers a production deployment.

## ⚠️ Temporary database fallback — read this first

Vercel has no database of its own. Until an external database is
configured, `api/index.php` seeds a throwaway SQLite database in
`/tmp` from `database/vercel-seed.sql` on cold start. The seed
contains only schema, the 17 roles / 75 permissions, the 10
illustrative examination categories, the default 30% platform
commission rule, the 3 subscription plans (Free/Starter/
Professional), the 5 seeded CMS pages (About/Contact/Privacy/Terms/
FAQ), navigation menus (header/footer/mobile) and article/resource
categories — **no users, courses, institutions or transactions**.

This is **ephemeral**: `/tmp` resets on cold starts and differs per
instance, so on Vercel today:

- registrations, teacher/institution applications, directory edits
  and audit logs **do not persist**;
- sessions/cache live in that same throwaway database, so users may
  be logged out on cold start;
- uploads go to `/tmp/storage` and **do not persist**.

**For real use, connect a permanent database** (Neon Postgres from
Vercel Storage, or external MySQL 8): set `DB_CONNECTION`, `DB_HOST`,
`DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (or
`DATABASE_URL`) in Vercel → Project → Settings → Environment
Variables, run `php artisan migrate --seed` against it, bootstrap the
Super Admin with `php artisan app:create-super-admin`, and redeploy.
Setting `DB_HOST` or `DATABASE_URL` disables the SQLite fallback
entirely. Also configure real SMTP (`MAIL_*`) and an SMS gateway
(`SMS_DRIVER=sparrow|aakash` + `SPARROW_*`/`AAKASH_AUTH_TOKEN`,
Phase 10) before inviting users — email and mobile OTP cannot
deliver with the log drivers. Scheduled content publishing
(`content:publish-scheduled`, hourly) needs a real scheduler/cron
on a permanent host; Vercel has none.

## Environment variables (Vercel, production)

Set in Vercel only — never commit real values:

| Variable | Purpose |
|---|---|
| `APP_NAME` | `ParikshyaMantra` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` (also forced off in `api/index.php`) |
| `APP_KEY` | Laravel encryption key (generated for production) |
| `APP_URL` | `https://parikshyamantra.vercel.app` |
| `INERTIA_SSR_ENABLED` | `false` (no SSR bundle/server on Vercel) |
| `APP_TIMEZONE` | `Asia/Kathmandu` |
| `LOG_CHANNEL` | `stderr` (Vercel runtime logs) |
| `SESSION_DRIVER` / `CACHE_STORE` | `cookie` / `array` (ephemeral per-instance DB cannot hold sessions/cache) |
| `QUEUE_CONNECTION` | `sync` (no workers on Vercel) |
| `SUPER_ADMIN_NAME` | Display name of the bootstrapped Super Admin |
| `SUPER_ADMIN_EMAIL` | Super Admin login email |
| `SUPER_ADMIN_PASSWORD` | Super Admin password (see below) |

## Super Admin on Vercel

There is no public Super Admin registration. On every cold start the
fallback creates-or-promotes the user named by `SUPER_ADMIN_EMAIL`,
assigns the `Super Admin` role, marks the email verified, and resets
the password whenever `SUPER_ADMIN_PASSWORD` changes.

**To set your own password:** Vercel → Project → Settings →
Environment Variables → edit `SUPER_ADMIN_PASSWORD` → redeploy.
The new password takes effect on the next cold start. Once a
permanent database is connected, manage the account normally and
remove `SUPER_ADMIN_PASSWORD` from the environment.

## Demo accounts (testing only)

Off by default. Setting `DEMO_ACCOUNTS_ENABLED=true` and
`DEMO_ACCOUNT_PASSWORD` (min 10 chars) in Vercel creates demo
accounts — **demo Super Admin (full power!)**, student,
internal/external/assistant teachers, academic reviewer,
institution owner (Demo Institute) and academic/examination
manager — plus a labeled demo course, demo practice test, and a
verified Demo Institute with Demo Batch 1 (demo student + demo
teacher), an upcoming demo schedule and a Free subscription, and lists
the accounts with click-to-fill on the login page. The password resets from env on cold
start, like the Super Admin bootstrap.

**WARNING: anyone can use the demo Super Admin while demo mode is
on. Disable before real users/data:** set `DEMO_ACCOUNTS_ENABLED=false`
(or remove both variables) and redeploy. Demo data created in a
permanent database must then be deleted manually.

## AI learning (Phase 11)

Optional. Set `AI_API_KEY` (+ `AI_BASE_URL`/`AI_MODEL` for
OpenAI-compatible providers) to enable full AI; without it the
assistant/summarizer run in clearly-labeled basic mode. See
`docs/ANALYTICS-AI.md`. `planner:daily-reminders` is scheduled
daily 07:00 and needs a permanent host/cron in production.

## Local development

See `README.md` and `docs/ENVIRONMENT.md`. Locally the Vercel
fallback never runs (it activates only when the `VERCEL` env var is
present and no external database is configured).
