# Commerce & Financial Management (Phase 9)

Centralized commerce for courses, mock/practice tests, test packages,
material packages, course packages, student subscriptions and
institutional packages. **Manual verification is the primary payment
method**; online gateways are integrated but stay disabled until
merchant credentials are configured.

> ⚠️ Real money needs a permanent database first. The Vercel deployment
> still uses ephemeral self-seeding SQLite — orders/payments reset on
> cold start. Connect Neon/MySQL + persistent storage before taking
> real payments. Demo mode is still ON (demo Super Admin included).

## Order workflow

Cart → Checkout → Payment → Verification → Enrollment/access → Invoice

- Cart (`cart_items`): add/remove/clear, already-owned items blocked,
  prices re-resolved server-side at checkout (snapshot is display only).
- Coupons: percent/fixed, min amount, max discount, validity window,
  total + per-user usage limits, product scope
  (all/course/test/package/subscription). Discount is allocated
  proportionally per line so commission is computed on discounted totals.
- Checkout is idempotent (`orders.idempotency_key` unique per user):
  double submit returns the same order. Tax comes from finance settings
  (default 0%). Free orders (total 0) fulfill immediately.
- Order statuses: `pending_payment → payment_submitted → paid`, plus
  `failed`, `cancelled`, `refunded`, `partially_refunded`. Every
  transition is written to `payment_status_logs`.

## Products & access grants

- `product_packages` (test/material/course package) + `package_items`;
  admin creates/publishes, teachers create own drafts for admin publish.
  Public catalogue at `/packages`.
- `student_subscription_plans` with feature flags
  (`all_courses`/`all_tests`/`all_materials`) + `user_subscriptions`;
  renewal extends from the current end date.
- Institutional packages = existing institution `subscription_plans`
  bought through checkout by a member with org permission `invoices.pay`;
  fulfillment activates/renews `organization_subscriptions` and mirrors a
  paid `institution_invoices` row.
- Grants: course enrollment (`source=order|package`),
  `user_test_access`, `user_material_access` (expiry + revocation).
  Paid test attempt, paid material download and paid course enroll check
  grants/subscription entitlements (`EntitlementService`).

## Manual payment (live now)

Central admin sets bank/eSewa/Khalti account details + instructions in
**Admin → Finance settings** (`finance.settings`, Admin/Super Admin only).
Buyer transfers, uploads proof (private disk, image/PDF ≤5MB) with claimed
amount + reference. Admin/Accountant (`finance.verify`) checks the
statement and approves **full payment only** (partial amounts are blocked
with a clear message) or rejects with a reason; buyer can re-upload.
Approval runs `PaymentService::markPaid`: payment transaction, fulfillment,
invoice, coupon redemption, per-item ledger splits, notifications.
Proof files are visible only to the buyer and finance staff.

## Gateways (adapters, disabled until merchant credentials)

Config in `config/payments.php` from environment; a gateway is enabled
only when credentials exist **and** its toggle is ON in finance settings.
Checkout shows gateway buttons only then. **Frontend success is never
trusted** — orders are marked paid only after server verification, amount
must equal order total, and duplicate callbacks are idempotent
(unique `provider + provider_txn_id`, already-paid returns success with
no double fulfillment/ledger).

### eSewa ePay v2
Env: `ESEWA_PRODUCT_CODE`, `ESEWA_SECRET_KEY`, optional
`ESEWA_FORM_URL` / `ESEWA_STATUS_URL` (defaults are the RC/sandbox URLs;
switch to production URLs from eSewa merchant pack).
Initiate = signed form POST (HMAC-SHA256 over
`total_amount,transaction_uuid,product_code`). Callback base64 payload
signature is verified over `signed_field_names`, then the transaction
status API is checked server-side.

### Khalti ePayment
Env: `KHALTI_SECRET_KEY`, optional `KHALTI_INITIATE_URL` /
`KHALTI_LOOKUP_URL` (defaults dev/sandbox). Initiate via API (amount in
paisa) → `payment_url`; callback `pidx` is verified through the lookup
API (status + amount) server-side.

### Fonepay
Env: `FONEPAY_MERCHANT_CODE`, `FONEPAY_SECRET_KEY`, `FONEPAY_API_URL`.
Requires Fonepay merchant onboarding. The signed request builder follows
their HMAC-SHA512 `dataValidation` pattern; callbacks are **refused**
until the merchant callback spec + credentials are provided and server
verification is wired — manual proof remains the path. Do not enable the
Fonepay toggle before that.

## Finance

- Permissions: `finance.view/manage` (existing) + `finance.verify`,
  `finance.refund`, `finance.settings`, `finance.reports` (69 total).
  Accountant: verify + reports; settings: central admin only.
- Ledger (`financial_transactions`, immutable) is written **per order
  item**: sale + platform commission + teacher/assistant splits.
  Course items reuse the Phase 7 commission formula
  (course > teacher > platform, default 30%); test/package seller is the
  creator teacher, otherwise 100% platform. Splits reconcile exactly.
- Teachers see only their own earnings + own sales list; payout flow
  unchanged (min NPR 500, approve/pay, ledger debit).
- Refunds: buyer requests (full or per item), finance processes —
  access revoked, ledger reversal rows (incl. teacher earnings), invoice
  status updated, idempotent. Money is returned manually / via provider
  and recorded with `provider_refund_id`.
- Invoices: general `invoices` with sequential numbers, printable page
  (owner/admin only).
- Admin finance: dashboard (revenue today/month/total, pending queues,
  top products/teachers), orders, proof queue, refunds, transactions,
  ledger with CSV export, revenue reports (day/type/teacher/coupon) + CSV.
- `finance:subscription-reminders` (daily 08:00): expires finished
  subscriptions, sends 7/3/1-day renewal notifications (student + institution).

## Demo content (demo mode only)

Demo Paid Mock Test (NPR 299), Demo Test Package (NPR 499, includes paid
mock + practice test) and coupon `DEMO10` (10%) are created idempotently
under the demo gate so the manual checkout/proof flow is testable with
the demo student + demo Super Admin/accountant verification.
