# Environment Configuration

Copy `.env.example` to `.env`, then run `php artisan key:generate`.
**Never commit `.env` or real secrets.** The Phase 1 zip excludes `.env`.

## Application

| Variable | Meaning | Local | Production |
|---|---|---|---|
| `APP_NAME` | Display name | `ParikshyaMantra` | `ParikshyaMantra` |
| `APP_ENV` | Environment | `local` | `production` |
| `APP_KEY` | Encryption key (generated) | generated | generated on server, kept secret |
| `APP_DEBUG` | Debug error pages | `true` | **`false`** (enables branded Inertia error page) |
| `APP_URL` | Canonical URL | `http://localhost:8000` | `https://your-domain` |
| `APP_TIMEZONE` | App timezone | `Asia/Kathmandu` | `Asia/Kathmandu` |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | Language / fallback | `en` / `en` | `en` / `en` (Nepali `ne` strings added per phase) |
| `APP_MAINTENANCE_DRIVER` | Maintenance mode store | `file` | `file` or `database` |
| `BCRYPT_ROUNDS` | Password hashing cost | `12` (tests use 4) | `12` |

## Logging

| Variable | Meaning |
|---|---|
| `LOG_CHANNEL=daily` | Rotating daily log files in `storage/logs/` (14 days kept by Laravel default). |
| `LOG_LEVEL` | `debug` locally, `warning` or `error` recommended in production. |
| `LOG_DEPRECATIONS_CHANNEL` | `null` to ignore deprecation logging channel. |

## Database

Local development uses SQLite (`DB_CONNECTION=sqlite`, file `database/database.sqlite`).
Production uses **MySQL 8** with `utf8mb4`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=parikshyamantra
DB_USERNAME=parikshyamantra
DB_PASSWORD=<secret>
```

See `docs/DATABASE-STRATEGY.md`. Note: the current build machine has no
MySQL server or `pdo_mysql`, so Phase 1 migrations were executed and
tested on SQLite; they avoid engine-specific types and must be run on
MySQL at deployment and verified there.

## Sessions, cache, queues

Defaults need no extra services (database-backed tables ship with the
default migrations):

```dotenv
SESSION_DRIVER=database
SESSION_LIFETIME=120
CACHE_STORE=database
QUEUE_CONNECTION=database
```

When Redis is available in production, switch to:

```dotenv
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=<secret or null>
REDIS_PORT=6379
```

Queue workers: `php artisan queue:work` (run under a supervisor in production).

## Mail

`MAIL_MAILER=log` locally (mail written to log). Production: `smtp` with
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.

## File storage

| Disk | Root | Use |
|---|---|---|
| `local` (default, `FILESYSTEM_DISK=local`) | `storage/app/private` | Default private storage |
| `private` | `storage/app/private` | Exam materials, question attachments, student documents — **never web-accessible directly**; served only through authorized controllers |
| `public` | `storage/app/public` → `public/storage` symlink | Public assets only (run `php artisan storage:link`) |
| `s3` | AWS bucket (`AWS_*` vars) | Optional object storage in later phases; private materials require a private bucket + signed URLs |

## API / Sanctum

Sanctum needs no env vars for token auth. `config/sanctum.php` holds
stateful domains (for SPA cookie auth if adopted later) and token
expiration (currently `null` = tokens do not expire; revisit in the
Identity/API phase). Flutter app will use bearer tokens against
`/api/v1/...` endpoints added in later phases.

## Frontend

`VITE_APP_NAME` is exposed to the Vue app for page titles. Rebuild assets
(`npm run build`) after changing it.

## Composer platform note (build machine)

The build machine's PHP 8.3.6 lacks `bcmath`, `zip`, `intl`, `gd` and
`pdo_mysql`. Composer was run with `--ignore-platform-req` for those
extensions only. The production server must provide the standard Laravel
extensions (bcmath, ctype, curl, dom, fileinfo, json, mbstring, openssl,
pdo_mysql, tokenizer, xml; zip/intl/gd recommended for later phases).

## Identity (Phase 2)

| Variable | Meaning |
|---|---|
| `SUPER_ADMIN_NAME` / `SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD` | Read ONLY by `php artisan app:create-super-admin --from-env`. No public Super Admin registration exists. Remove the password from the environment after bootstrapping. |
| `SMS_DRIVER` | `log` (default) writes OTP codes to the application log — **local development only**. Production must use a real SMS gateway integration. |
| `SMS_API_KEY` / `SMS_API_SECRET` / `SMS_SENDER_ID` | SMS gateway credentials (when a gateway is connected). |
| `SMS_OTP_EXPIRY_MINUTES` | Mobile OTP lifetime (default 10). |
| `SMS_OTP_MAX_ATTEMPTS` | Max wrong-code attempts per OTP (default 5). |

Email verification and password reset use the mail settings above —
production requires working SMTP or verification/reset mail will not
arrive. See `docs/IDENTITY.md` for the full identity design.
