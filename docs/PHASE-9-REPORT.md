# Phase 9 Report — Commerce & Financial Management

## Before-phase inspection
- Existing: manual admin-verified course orders, immutable
  `financial_transactions` ledger, commission course > teacher > platform
  (30% default), teacher earnings own-only, payouts NPR 500,
  institution subscription plans + manual institution invoices,
  paid courses/tests/materials locked. 148 tests, 17 roles / 65 permissions.
- Approach: generalize orders with `order_items` (backfilled from legacy
  orders), add cart/coupons/checkout, manual proof verification as the
  primary payment path, gateway adapters gated by merchant credentials,
  per-item fulfillment + ledger, refunds with reversals. Legacy manual
  orders and ledger references keep working.

## Delivered
- Products: courses, paid tests, test/material/course packages
  (`/packages` catalogue, teacher drafts → admin publish), student
  subscription plans with all-access flags, institutional packages.
- Access grants: enrollments, `user_test_access`, `user_material_access`;
  paid attempt/download/enroll check entitlements.
- Cart + coupons (limits/expiry/scope, proportional allocation) +
  idempotent checkout + tax setting + free-order fulfillment.
- Manual payment: finance settings (bank/eSewa/Khalti details),
  private proof upload, verification queue (full amount only),
  reject/re-upload, proof privacy.
- Gateways: eSewa ePay v2 (HMAC signature + status API), Khalti
  (initiate + lookup), Fonepay signed builder (merchant onboarding
  required, callbacks refused until spec/credentials). Disabled until
  env credentials + admin toggle; never trust frontend success;
  duplicate callbacks idempotent; every status change logged.
- Invoices (printable, owner/admin), refunds full/partial with access
  revocation + ledger reversals, subscription renewals + daily
  reminder/expiry command.
- Finance admin: dashboard, orders, proofs, refunds, transactions,
  ledger + CSV, revenue reports + CSV, coupons/packages/student plans,
  settings. Permissions +4 = 69 (`finance.verify/refund/settings/reports`).
- Demo: Demo Paid Mock Test NPR 299, Demo Test Package NPR 499,
  coupon DEMO10 (demo gate only). Demo mode stays ON.

## Verification
- `migrate:fresh --seed`: 17 roles, 69 permissions, 10 categories,
  1 commission rule, 3 institution plans, 0 users.
- Tests: 161 passed (13 new commerce tests: cart/coupon math+limits,
  checkout idempotency, proof approve/reject/privacy/partial block,
  package/material/subscription/institution fulfillment, eSewa
  valid/forged/frontend-only/duplicate, Khalti lookup amount mismatch,
  refund full/partial reversals, renewal + reminders, teacher isolation,
  settings central-only, reports/invoice privacy, free order, gateway
  disabled honesty).
- `npm run build` OK. `vercel-seed.sql` regenerated + reload-verified
  (69 permissions, 0 users) + secret scan clean.

## Limitations / warnings
- Gateways need merchant credentials to enable (see docs/COMMERCE.md);
  manual verification is live now. Fonepay callbacks refused until
  merchant spec/credentials.
- **Demo mode still ON** including demo Super Admin — disable before
  real users/data.
- Vercel DB still ephemeral self-seeding SQLite: **real money needs
  Neon/MySQL + persistent storage first** (orders, proofs, earnings
  reset on cold start). SMTP/SMS log drivers; notifications in-app.
