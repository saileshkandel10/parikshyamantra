# Database & Migration Strategy

## Engines

- **Production:** MySQL 8, `utf8mb4` / `utf8mb4_unicode_ci` (Nepali Unicode must round-trip).
- **Local / tests:** SQLite (`:memory:` in PHPUnit). Migrations must avoid
  engine-specific column types so they run identically on both; verify on
  MySQL at deployment before claiming a phase works on MySQL.

## Phase 1 tables (framework/package foundations only)

| Migration | Tables |
|---|---|
| `0001_01_01_000000_create_users_table` | `users`, `password_reset_tokens`, `sessions` |
| `0001_01_01_000001_create_cache_table` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table` | `jobs`, `job_batches`, `failed_jobs` |
| `*_create_personal_access_tokens_table` | `personal_access_tokens` (Sanctum) |
| `*_create_permission_tables` | `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (Spatie) |

No business tables, no seeded users/roles, no fake data in Phase 1.

## Conventions for future phases

1. **Naming:** plural snake_case tables, singular models, `*_id` foreign keys,
   pivot tables alphabetical singular (`course_teacher` style), timestamps on
   every business table, soft deletes only where recovery is a requirement.
2. **Keys & indexes:** `id` bigint primary keys; every foreign key indexed
   (Laravel does this via `foreignId()->constrained()`); add composite
   indexes for real query patterns (e.g. `organization_id + status`);
   unique constraints enforce business invariants in the database, not only
   in PHP.
3. **Foreign keys:** explicit `onDelete` behaviour chosen per relationship —
   never cascade-delete user/exam/financial history silently.
4. **Organization isolation:** institution-owned rows carry
   `organization_id`; all queries are scoped (global scope or explicit
   service scoping) and Policies verify ownership. Cross-organization
   access must be impossible, and tests must prove it.
5. **Historical results are immutable:** when an exam attempt is submitted,
   the question text, options and correct answer are **snapshotted** into the
   attempt record (or referenced by immutable question version). Editing a
   question later creates a new version and can never change a past result.
6. **Answers never leak:** correct answers are stored server-side only and
   are never included in payloads sent during an active examination.
7. **Categories are data:** examination categories/subjects are database
   records managed by central admin — never hardcoded enums in code
   (status enums for workflow states are fine).
8. **Money:** integer minor units (paisa) or `decimal(12,2)` — never float.
   Financial writes run inside DB transactions.
9. **Audit logs:** sensitive actions (role changes, publication decisions,
   financial operations, result changes) write audit records with actor,
   action, subject and before/after where relevant.
10. **Migrations are append-only:** never edit a shipped migration; add a new
    one. Never run destructive commands (`migrate:fresh`, `db:wipe`) on
    production. Rollbacks must be safe or explicitly documented as one-way.
11. **Seeders:** only real reference data (e.g. roles/permissions in the
    Identity phase, admin-managed categories). No fake production data;
    factories are for tests/local only.
12. **Pagination:** large datasets are always paginated server-side.
