# Phase 10 Report — Content Management & Communication

## Before-phase inspection
- Existing: study materials (private disk, free/enrolled/paid policy,
  `user_material_access`), in-app database notifications, log mail/SMS,
  OTP service, PermissionMatrix (69), DemoAccounts gate, PublicLayout
  hardcoded nav, static Home hero. 161 tests, 17 roles.
- Approach: one shared workflow trait/service for pages/articles/
  notices/materials, generic admin content UI, DB menus/banners with
  fallbacks, preference-aware dispatcher for in-app/email/SMS.
  Audit found the LMS materials index returned raw models (file_path
  in payload) — fixed to a serializer without private paths.

## Delivered
- Workflow: draft/submitted/under_review/approved/published/rejected/
  correction/archived, publish_at/expires_at, author/reviewer, review
  comment, `content_revisions` snapshots on create/edit/transition,
  audit log, public scope, hourly `content:publish-scheduled`
  (approved+due → published + notify notices/articles). Permissions
  +6 = 75 (`content.view/create/edit/review/publish`,
  `communication.manage`; `content.manage` kept). No self-approve/
  publish except Super Admin.
- CMS pages (sanitized EN/NE HTML, template, footer, SEO, workflow),
  `/page/{slug}`, slug-change 301 redirects; seeded published
  About/Contact/Privacy/Terms/FAQ (neutral, NE titles, no invented
  contact details). Legacy `/about` renders the CMS page.
- Navigation menus header/footer/mobile + items (parent, EN/NE,
  URL|page, icon, sort, active, target, visibility), admin builder
  with reorder, URL validation, shared Inertia `navigation` prop,
  DB menus in PublicLayout with fallback; seeded header/footer/mobile.
- Homepage banners (EN/NE, public image+alt, link/button, window,
  draft/published) + Home hero slider (auto-advance/dots/swipe),
  fallback hero preserved.
- Articles blog/current_affairs + categories, tags, exam mapping,
  featured, views, affairs_date, SEO, workflow/schedule; public
  `/blog`, `/current-affairs` (+detail) search/filter/month, related,
  share links, JSON-LD Article.
- Notices (5 types, audience incl. organization, exam mapping, private
  attachment via authorized route, pinned, notify_on_publish);
  guests see audience=all only, targeted/org isolation enforced;
  publish dispatches to audience.
- Resources: resource-category tree, materials extended (slug,
  access_level free/registered/enrolled/paid, price, language,
  size/mime/pages, SEO, workflow), private-disk only, payloads never
  contain file_path/storage URL, authorized download + inline PDF
  viewer + 15-min signed URL, public `/resources` catalogue/detail,
  admin + teacher(own) management with workflow.
- SEO: meta/OG/canonical/robots on pages/articles/notices/materials/
  courses/tests/packages, `Seo.vue`, dynamic `/sitemap.xml` (1h cache,
  published+indexable only), `/robots.txt`, slug redirects.
- Email: branded layout + queued mailables (welcome, order paid, proof
  rejected, result released, certificate, notice, subscription
  expiry) hooked into existing flows, `email_logs`, admin
  Communication settings + test email, SMTP env documented.
- SMS: gateway interface, log default, Sparrow + Aakash adapters
  (env-gated), masked `sms_logs` with redacted responses, +977
  normalization, OTP via gateway, admin status + test to own verified
  phone only.
- Preferences + dispatcher (7 categories × in-app/email/SMS, system
  always in-app+email), profile UI, notification centre category
  filter/mark-all/deep links, admin broadcast (all/role/organization,
  queued, audited, throttled, preference-aware).
- Demo gate: 2 banners, 1 blog, 1 current-affairs, 1 notice, resource
  category + free demo PDF (regenerated if ephemeral file missing),
  published, idempotent. Demo mode stays ON.

## Verification
- `migrate:fresh --seed`: 17 roles, 75 permissions, seeded pages/
  menus/categories, 0 users.
- Tests: 178 passed (17 new Phase 10 tests: workflow/self-approve/
  scheduled/expiry/revisions, page/menu/banner fallback+render,
  blog/CA filters, notice audience/org isolation + attachment auth,
  paid resource 403/grant/payload privacy/signed URL expiry, SEO/
  sitemap/redirect, email queue + preference blocking, SMS log +
  Sparrow/Aakash via Http::fake + disabled fallback, broadcast
  segment+prefs). Permission-count assertion updated 69 → 75.
- `npm run build` OK. `vercel-seed.sql` regenerated + reload-verified
  (75 permissions, 5 pages, 27 menu items, 0 users) + secret scan clean.

## Limitations / warnings
- Real email needs SMTP credentials (`MAIL_*`); real SMS needs
  Sparrow/Aakash credentials (`SMS_DRIVER` + provider env). Log
  drivers until then — OTP codes are not delivered to real phones.
- **Demo mode still ON** including demo Super Admin — disable before
  real users/data.
- Vercel DB/storage still ephemeral self-seeding SQLite: content,
  uploads and logs reset on cold start until Neon/MySQL + persistent
  storage are connected. Seeded pages/menus/categories are in
  `vercel-seed.sql`; demo content re-ensures per instance.
