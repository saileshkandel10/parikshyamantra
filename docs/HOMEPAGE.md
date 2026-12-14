# Homepage Redesign — PW-Inspired Nepal Education Platform

Delivered 2026-12-14. The public homepage, header and footer were redesigned
using pw.live only as a structural/UX reference (content density, section
hierarchy, card patterns). All branding, copy and illustrations are original
ParikshyaMantra work; no Physics Wallah assets were used.

## Brand (supersedes the earlier Aarem palette on public + shared UI)

| Token | Value |
|---|---|
| Primary | `#1557A6` |
| Secondary / navy | `#0B2545` |
| Accent | `#F59E0B` |
| Background | `#F5F7FB` / white |
| Typography | Inter (English), Mukta + Noto Sans Devanagari (Nepali) |
| Tagline | Learn. Practice. Achieve. |
| Hero headline | अब तयारी स्मार्ट, सफलता निश्चित! |

Palette lives in CSS variables in `resources/css/app.css`; dashboards inherit
the same variables. Logo is the user-supplied navy/amber open-book + flame + check mark with
"परीक्षा मन्त्र" wordmark (despeckled/trimmed, transparent background;
`public/images/logo.png` header, `logo-white.png` navy footer,
`logo-icon.png` book/flame icon, favicon/icon sizes 32/192/512,
apple-touch icon and `og-image.png`). Because the GitHub snapshot deployment
is UTF-8 text only, identical base64 copies live in `resources/brand/*.b64`
and are served by `BrandAssetController` at `/images/{file}` when the binary
is absent on the host; header, footer, auth and dashboard layouts all use
`AppLogo.vue`.

## Header / footer

Sticky header: full logo (wordmark in artwork), nav (All Courses, Loksewa, Government Exams,
Banking, Teaching, Entrance Exams, Mock Tests, Study Materials) with
keyboard-accessible mega menus (hover/focus, `aria-expanded`, Esc closes),
expanding search (`/search`), Login/Register or avatar menu (Dashboard,
Profile, Log out), and a mobile drawer with accordion sections.

Footer is navy with Learn / Exam Categories / Company columns, social icons
(linked to the contact page until real profile URLs are configured), and the
admin-managed DB footer menu (Phase 10) rendered as quick links with a spec
fallback.

## New public catalogues

- `GET /courses` — published courses; search, category, free/paid, level,
  sort (newest/price). Cards show thumbnail or gradient fallback, instructor,
  lessons, duration, NPR price, compare-at price + discount when configured
  (`courses.compare_at_price`, editable in the course form), Enroll Now.
  Ratings are omitted — there is no reviews system yet, so none are invented.
- `GET /courses/{slug}` — public detail: curriculum preview (lesson titles,
  types, durations, free-preview badges only — never bodies, video URLs or
  file paths), instructor, price, enroll CTA wired to the existing flows
  (free enroll / cart checkout / login), related courses.
- `GET /mock-tests` — published platform tests; search, category, type
  (practice/mock/examination/daily/subject/previous_year/full_length),
  free/paid. `exam_tests.is_previous_year` flags previous-year sets.
  Start Test goes to the student test page (guests are sent to login).
  Organisation-only tests and answer keys never appear.
- `GET /search?q=` — unified grouped results: examinations, courses, mock
  tests, study materials, articles/current affairs, notices. Private file
  paths are never exposed.
- `POST /app-waitlist` — mobile-app launch waitlist (`app_waitlist` table,
  unique email, validated, throttled, idempotent).

## Homepage sections

Reusable components in `resources/js/Components/Home/`
(`SectionHeading`, `CourseCard`, `TestCard`, `CategoryIcon`,
`HeroIllustration`, `Reveal`):

1. Hero — navy gradient, Nepali headline, search field
   (“कुन परीक्षाको तयारी गर्दै हुनुहुन्छ?”), Explore Courses / Start Free
   Mock Test CTAs, trust chips (no fabricated statistics), original SVG
   illustration of a Nepali teacher (dhaka topi) and students, labelled
   illustrative. Admin DB banners render as a promo slider strip below.
2. Exam categories — 14 cards (Loksewa Aayog, Teacher Service Commission,
   Nepal Police, Nepal Army, Armed Police Force, Banking, NRB, Engineering,
   Health Service, Agriculture, CEE, IOE, CMAT, Other) with custom SVG
   icons; real course/test counts shown only when non-zero.
3. Popular courses — real published courses, horizontal scroll.
4. Live classes — real upcoming/live + recorded tabs, LIVE badge,
   Asia/Kathmandu times; join/recording stay behind enrolled-only routes,
   meeting URLs never exposed.
5. Free mock tests — Daily quiz / Loksewa / Subject-wise / Previous-year /
   Full-length entry cards plus real free tests.
6. Why choose ParikshyaMantra — six features.
7. Results & success stories — clearly labelled **demo placeholders**
   (“Demo Student”, no invented achievements or statistics) until verified
   stories exist.
8. Study materials — category entry cards + latest real materials.
9. Become an instructor — “Share Your Knowledge. Inspire Nepal.” →
   teacher application.
10. Latest updates — real notices (vacancy/result/admit-card/announcement)
    and current affairs tabs, plus blog articles.
11. App promotion — honest “Coming Soon” with working email waitlist.
12. Footer (above).

## Performance / SEO / accessibility

Semantic landmarks, single H1, skip link, focus-visible outlines, 44px+
touch targets, lazy-loaded images, scroll-reveal respecting
`prefers-reduced-motion`, meta description/canonical/OpenGraph/Twitter via
the shared `Seo` component, JSON-LD `Organization` + `WebSite` +
`SearchAction` on the homepage, sitemap now includes `/courses`,
`/courses/{slug}` and `/mock-tests`.

## Honest limitations

- Success stories are demo placeholders; replace with verified stories.
- The mobile app does not exist yet — waitlist only.
- Social icons link to the contact page until real URLs are provided.
- Demo mode remains ON (demo Super Admin on the login page) and the Vercel
  database is still ephemeral — see `docs/DEPLOYMENT.md`.

## Premium polish + rich demo content (2026-12-14)

Navbar redesigned: navy top strip (tagline; Notices / Current Affairs /
Become an Instructor), white glass sticky bar with scroll shadow, pill nav
hover with amber underline-grow, refined mega menus with featured Free Mock
Test panel, expanding search pill, prominent **Login** (navy outline) and
**Sign Up** (blue→navy gradient) buttons visible on desktop and mobile,
slide-in mobile drawer with big Login/Sign Up CTAs, active-route indicator.
Animation system in `resources/css/app.css` (single easing, card lift,
arrow slide, icon pop, hero float, live pulse, dhaka-pattern strip,
staggered reveal) with `prefers-reduced-motion` respected.

Demo mode now seeds rich labeled Demo content (idempotent, demo gate only):
5 examinations, 5 subjects/10 topics, 7 published demo courses (Loksewa
Kharidar, Banking Assistant, TSC, CEE, Nepal Police, GK+IQ free, Getting
Started) with sections/lessons and 3 demo teachers, 7 live classes
(1 live now, 4 upcoming, 2 recorded — relative times refreshed on
bootstrap), 15 published demo questions, 8 published demo tests (daily
quiz, Loksewa full mock, subject-wise, previous-year, banking, CEE, paid
mock, practice), 7 study materials, 6 notices, 3 blog + 3 current
affairs, 2 packages, 3 banners. Login panel unchanged (8 accounts).
Disable demo mode before real users/data.

Hero headline uses the user-supplied **Ganess** font (legacy Preeti
ASCII-mapped, no Unicode Devanagari glyphs): headline converted
Unicode→Preeti (`ca tof/L :df6{, ;kmntf lgZlrt`, visually verified
against Mukta rendering; `!` rendered in fallback sans as Ganess maps
`!` to १), Unicode text kept in `aria-label`/visually-hidden span for
SEO and screen readers. OTF converted to woff2 (18 KB) via fontTools,
served at `/fonts/ganess.woff2` (base64 copy in `resources/brand/`
for the text-only snapshot deployment), `font-display: swap`, preloaded
on the homepage only. All other Nepali remains Mukta/Noto.
