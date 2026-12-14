# Phase 7 Report — Multi-Teacher LMS and Marketplace

Implemented on top of Phases 1–6 (113 tests) without breaking shipped
migrations. See `docs/MARKETPLACE.md` for the full design, commission
formula and limitations.

## Delivered

- Teacher types internal/external/guest/assistant/academic_reviewer;
  Guest Teacher + Academic Reviewer roles (17 roles, 60 permissions).
  Applicants choose internal/external/guest/assistant; academic
  reviewer is admin-appointed with audited role sync. Profiles with
  bilingual headline/bio, slug, intro video allowlist, social links,
  public toggle, verification status and subject/category
  specializations; public `/teachers/{slug}` (verified + public only,
  no contact/financial data).
- Course ownership (platform/teacher/organization), co-instructor and
  assistant invitations with accept/decline, revenue shares and
  permission flags; CoursePolicy enforces edit/review/publish/student/
  earnings boundaries. Assistants grade and manage students by default
  without edit or aggregate-earnings access.
- Curriculum builder: sections + video/text/pdf/assignment/quiz/live
  lessons, reorder, private PDF files. Assignments with private
  submissions, grading queue and notifications. Quiz lessons complete
  on submitted exam attempts. Live classes with encrypted meeting URL,
  enrolled-only join window (15 min before → end), recordings and
  schedule notifications. Announcements notify enrolled students.
- Course workflow Draft → Submitted → Under Review → Approved →
  Published with reject/request-changes comments, self-approval block
  and publish readiness (including shares summing to 100% for paid
  courses). Editing published courses keeps them published.
- Commission rules with course > teacher > platform priority, seeded
  30% platform default, assistant-pool formula, exact-to-gross
  rounding. Immutable financial ledger; manual admin-verified orders
  generate earnings + enrollment idempotently; refunds write reversals
  and cancel enrollment.
- Teacher earnings (own rows only) and payout requests (min NPR 500,
  pending cap, encrypted masked account); admin/accountant finance,
  commission, payout and teacher management; course review queue.
- Teacher dashboard with real stats; student course page with sections,
  instructors, assignments, live classes and announcements; catalogue
  instructor names with public-profile links.

## Verification

- `migrate:fresh --seed` (SQLite): 17 roles, 60 permissions,
  10 categories, 1 platform commission rule, 0 users/courses/
  transactions.
- Full test suite: 128 tests passing (113 prior + 15 marketplace),
  covering teacher types/application, public-profile privacy,
  co-instructor permissions, workflow/self-approve/readiness,
  curriculum types/reorder, assignment isolation/grading, quiz
  completion, live join window + URL secrecy, announcements,
  commission priority/split/rounding, ledger immutability, idempotent
  order-paid, refund reversal, earnings isolation and payout rules.
- `npm run build` succeeds; Vercel seed regenerated without
  users/courses/transactions.

## Limitations / next steps

- No payment gateway: manual/admin-verified orders only.
- Ephemeral Vercel SQLite remains — connect Neon/MySQL + persistent
  storage before real teachers, sales, exams or payouts.
- SMTP/SMS log drivers; in-app notifications only.
- Payout account numbers and meeting URLs are encrypted with
  `APP_KEY`; keep it stable.
- Suggested next phase (awaiting user prompt): payments gateway
  (eSewa/Khalti) + permanent database, or institution depth.
