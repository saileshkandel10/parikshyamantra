# Content Management & Communication (Phase 10)

## Content workflow
Shared by CMS pages, articles, notices and study materials
(`HasContentWorkflow` trait + `ContentWorkflowService`):

`draft → submitted → under_review → approved → published`, with
`rejected` / `correction` (comment required, back to author),
`unpublish`, `archive`, `restore`. Fields: `status`, `author_id`
(materials: `uploaded_by`), `reviewer_id`, `review_comment`,
`publish_at`, `expires_at`, `published_at`.

- Public scope = `published AND (publish_at IS NULL OR publish_at <= now)
  AND (expires_at IS NULL OR expires_at > now)`.
- No self-approve / self-publish except Super Admin.
- Every create/edit/transition writes a `content_revisions` snapshot
  (private file paths excluded) and an audit log row.
- `php artisan content:publish-scheduled` (scheduled hourly) publishes
  approved items whose `publish_at` is due and notifies audiences
  (notices + articles).
- Permissions (75 total): `content.view/create/edit/review/publish`
  plus legacy `content.manage` and `communication.manage`.
  Content Editor: create/edit own + submit. Academic Manager/Admin:
  review/approve/publish. Academic Reviewer: view/review.
  Teachers: create/edit own materials + submit.
- Generic admin UI: `/admin/content/{pages|articles|notices|materials|banners}`
  (list, create, edit with revision history, preview, workflow actions),
  `/admin/content/menus`, `/admin/content/categories`,
  `/admin/communication`.

## Pages, menus, banners
- `cms_pages`: EN/NE title/body (HTML sanitized — scripts, event
  handlers and `javascript:` URLs stripped), template, footer flag,
  sort, SEO fields, workflow. Public `/page/{slug}`; legacy `/about`
  renders the CMS About page. Seeded published About/Contact/Privacy/
  Terms/FAQ with neutral text and NE titles (no invented address/phone).
- `navigation_menus` (header/footer/mobile) + items (parent, EN/NE
  label, URL or CMS page, icon, sort, active, target, visibility
  all/guest/auth). Admin builder with up/down reorder; URLs must be
  internal paths or http(s). Shared Inertia `navigation` prop;
  PublicLayout renders DB menus with a hardcoded fallback.
  Seeded: Home, Examinations, Courses (auth), Packages, Blog, Current
  Affairs, Notices, Resources, Login/Register (guest), footer pages.
- `homepage_banners`: EN/NE title/subtitle, public-disk image + alt,
  link/button, sort/active/start/end, draft/published. Home hero is a
  slider (auto-advance, dots, swipe) when active in-window banners
  exist, otherwise the previous hero.

## Articles, notices, resources
- `articles` (`blog` | `current_affairs`) + `article_categories`:
  slug, EN/NE title/excerpt/body, cover, author, tags JSON, exam
  category/examination mapping, featured, views, `affairs_date`, SEO,
  workflow + scheduling. Public `/blog`, `/blog/{slug}`,
  `/current-affairs`, `/current-affairs/{slug}` with search and
  category/tag/exam filters, month filter for current affairs,
  related articles, share links and JSON-LD `Article`.
- `notices`: type (notice/announcement/result/vacancy/admit_card),
  audience (all/students/teachers/institutions/organization + org id),
  examination mapping, private attachment (authorized download only),
  pinned, workflow/schedule/expiry, `notify_on_publish`. Public
  `/notices` + detail; guests see audience=all only, targeted notices
  only for matching users, organization notices are org-isolated.
  Publishing dispatches to the audience via notification preferences.
- Study materials extended: `resource_categories` tree, slug,
  `access_level` free/registered/enrolled/paid (legacy `access` kept in
  sync), price, language, file size/mime/pages, SEO, workflow.
  Files are on the **private disk only**; payloads never contain
  `file_path` or a storage URL. Download + inline PDF viewer go through
  authorized controllers (free: guest; registered: login; enrolled:
  course enrollment; paid: `user_material_access` grant — including
  package grants — or `all_materials` subscription; owner/admin/
  reviewer preview). A 15-minute signed download URL is offered after
  the access check. Public `/resources` catalogue + detail with
  search/category/exam/type/access filters.

## SEO
Meta title/description (EN/NE), OG image, canonical, robots on pages,
articles, notices, materials, courses, tests and packages. `Seo.vue`
renders Inertia Head meta/OG/Twitter/canonical/robots + JSON-LD slot.
`/sitemap.xml` (published + indexable pages/articles/notices/
examinations/courses/packages/resources, cached 1h), `/robots.txt`.
Slug changes record `content_redirects`; public controllers 301.

## Email
Branded layout (`emails/branded`) + queued `BrandedMail` templates:
welcome, order paid, proof rejected, result released, certificate
issued, notice published, subscription expiry — hooked into the
existing flows. `email_logs` records to/subject/template/status/error.
Admin → Communication shows mail driver/from status and can send a
test email to self. Configure SMTP via `MAIL_*` env (see
`.env.example`); log driver until then.

## SMS
`SmsGateway` interface with `LogSmsDriver` (default),
`SparrowSmsDriver` (POST `https://api.sparrowsms.com/v2/sms/`,
`SPARROW_TOKEN`/`SPARROW_FROM`) and `AakashSmsDriver`
(POST `https://sms.aakashsms.com/sms/v3/send`, `AAKASH_AUTH_TOKEN`).
`SMS_DRIVER=log|sparrow|aakash`, gated by credentials (missing
credentials fall back to log with a warning). `sms_logs` stores masked
number, provider, status and redacted response. Nepal numbers are
normalized to +977. Mobile OTP delivery uses the gateway. Admin test
SMS goes only to the admin's own verified phone.

## Preferences, dispatcher, broadcast
`notification_preferences` per user × category
(exams/results/courses/orders/notices/subscription/system) ×
in-app/email/SMS; profile UI at `/profile`. `NotificationDispatcher`
respects preferences; system always sends in-app + email.
Notification centre (`/notifications`, student page too) filters by
category, mark-all-read, deep links. Admin broadcast to all/role/
organization segments over chosen channels, queued
(`SendBroadcastJob`), audited, throttled, preference-aware.

## Demo content (demo gate only)
2 banners, 1 blog article, 1 current-affairs article, 1 notice,
resource category + free demo PDF material (minimal valid PDF on the
private disk, regenerated if ephemeral storage loses it), all
published and idempotent. Demo mode stays ON — disable before real
users/data.
