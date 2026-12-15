<?php

/*
|--------------------------------------------------------------------------
| Vercel serverless entry point
|--------------------------------------------------------------------------
|
| Vercel only allows function entry points inside the `api` directory, so
| this file forwards every request to Laravel's normal front controller.
|
| On Vercel the deployment filesystem is read-only except /tmp, and each
| request may run on a fresh instance. Before Laravel boots we therefore
| point every writable cache at /tmp and pick drivers that need no local
| disk. These are only defaults: any value set in the Vercel project's
| Environment Variables wins. Locally (no VERCEL env var) nothing here
| changes behaviour.
|
*/

if (getenv('VERCEL')) {
    // Vercel routes every request to /api/index.php, so PHP reports that
    // as the script name and Laravel would treat /api as its base path
    // (asset URLs become /api/build/... and /api/health stops matching).
    // Normalize to the real front controller path.
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';

    $serverlessDefaults = [
        // Bootstrap caches + compiled Blade views must live in /tmp.
        'APP_CONFIG_CACHE' => '/tmp/config.php',
        'APP_EVENTS_CACHE' => '/tmp/events.php',
        'APP_PACKAGES_CACHE' => '/tmp/packages.php',
        'APP_ROUTES_CACHE' => '/tmp/routes.php',
        'APP_SERVICES_CACHE' => '/tmp/services.php',
        'VIEW_COMPILED_PATH' => '/tmp/views',
        // Uploads land in ephemeral /tmp storage (see docs/DEPLOYMENT.md).
        'FILESYSTEM_LOCAL_ROOT' => '/tmp/storage/private',
        'FILESYSTEM_PUBLIC_ROOT' => '/tmp/storage/public',
        // Logs go to Vercel's runtime logs, not a file.
        'LOG_CHANNEL' => 'stderr',
        // Cookie sessions survive across serverless instances (each
        // has its own ephemeral /tmp database, so database sessions
        // and cache do not). Array cache avoids permission-cache
        // serialization/locking issues in the throwaway SQLite DB.
        'SESSION_DRIVER' => 'cookie',
        'CACHE_STORE' => 'array',
        // No queue workers on Vercel; run jobs inline.
        'QUEUE_CONNECTION' => 'sync',
        // No Inertia SSR bundle/server on Vercel; render client-side.
        'INERTIA_SSR_ENABLED' => 'false',
    ];

    // Never expose stack traces in production, even if APP_DEBUG was
    // set true by mistake in the dashboard.
    if (getenv('APP_ENV') === 'production') {
        putenv('APP_DEBUG=false');
        $_ENV['APP_DEBUG'] = 'false';
        $_SERVER['APP_DEBUG'] = 'false';
    }

    foreach ($serverlessDefaults as $key => $value) {
        if (! getenv($key)) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    foreach (['/tmp/views', '/tmp/storage/private', '/tmp/storage/public'] as $dir) {
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
    }

    /*
    |----------------------------------------------------------------------
    | TEMPORARY self-contained database fallback
    |----------------------------------------------------------------------
    |
    | Vercel has no database of its own. Until an external database
    | (Neon Postgres / external MySQL) is configured, seed a throwaway
    | SQLite database in /tmp from database/vercel-seed.sql on cold
    | start so the site runs at all. The seed contains only schema,
    | the 15 roles / 29 permissions and the 10 illustrative examination
    | categories — no users. This is EPHEMERAL: /tmp resets on cold
    | starts and differs per instance, so registrations, applications,
    | directory edits, sessions and uploads do NOT persist. Setting
    | DB_HOST or DATABASE_URL in the Vercel Environment Variables
    | disables this fallback entirely and the external database is
    | used instead — do that for real use (docs/DEPLOYMENT.md).
    |
    */
    $hasExternalDb = getenv('DB_HOST') || getenv('DATABASE_URL');

    if (! $hasExternalDb) {
        foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => '/tmp/parikshyamantra.sqlite'] as $key => $value) {
            if (! getenv($key)) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }

        $sqlitePath = getenv('DB_DATABASE') ?: '/tmp/parikshyamantra.sqlite';

        try {
            if (! file_exists($sqlitePath) || filesize($sqlitePath) === 0) {
                $seedSql = file_get_contents(__DIR__.'/../database/vercel-seed.sql');
                // Build in a temp file, then rename, so a concurrent
                // request never sees a half-seeded database.
                $tmpPath = $sqlitePath.'.tmp.'.getmypid();
                $pdo = new PDO('sqlite:'.$tmpPath);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec($seedSql);
                $pdo = null;
                rename($tmpPath, $sqlitePath);
            }

            // Mobile Phase 2 schema top-up: a warm instance may hold a
            // /tmp database seeded before the profile/onboarding/OTP
            // schema existed. Add missing columns/tables idempotently
            // (fresh seeds already include them via vercel-seed.sql).
            $pdo = new PDO('sqlite:'.$sqlitePath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $userColumns = [];
            foreach ($pdo->query('PRAGMA table_info(users)') as $col) {
                $userColumns[$col['name']] = true;
            }
            $newUserColumns = [
                'date_of_birth' => 'date', 'gender' => 'varchar',
                'province' => 'varchar', 'district' => 'varchar',
                'municipality' => 'varchar', 'education_level' => 'varchar',
                'current_qualification' => 'varchar',
                'academic_background' => 'varchar',
                'institution_name' => 'varchar', 'graduation_year' => 'integer',
                'preferred_language' => "varchar not null default 'en'",
                'study_preferences' => 'text',
                'onboarding_step' => "integer not null default '0'",
                'onboarding_completed_at' => 'datetime',
                'terms_accepted_at' => 'datetime',
            ];
            foreach ($newUserColumns as $name => $type) {
                if (! isset($userColumns[$name])) {
                    $pdo->exec("ALTER TABLE users ADD COLUMN \"{$name}\" {$type}");
                }
            }
            $pdo->exec('CREATE TABLE IF NOT EXISTS "otp_codes" ("id" integer primary key autoincrement not null, "user_id" integer, "identifier" varchar not null, "purpose" varchar not null, "code_hash" varchar not null, "attempts" integer not null default \'0\', "expires_at" datetime not null, "consumed_at" datetime, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete cascade)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS "otp_codes_identifier_purpose_index" on "otp_codes" ("identifier", "purpose")');
            $pdo->exec('CREATE INDEX IF NOT EXISTS "otp_codes_user_id_purpose_index" on "otp_codes" ("user_id", "purpose")');
            $pdo->exec('CREATE INDEX IF NOT EXISTS "otp_codes_expires_at_index" on "otp_codes" ("expires_at")');
            // Mobile Phase 9 account-deletion requests (same top-up pattern).
            $pdo->exec('CREATE TABLE IF NOT EXISTS "account_deletion_requests" ("id" integer primary key autoincrement not null, "user_id" integer not null, "reason" text, "status" varchar not null default \'pending\', "reviewed_by" integer, "reviewed_at" datetime, "review_notes" text, "ip_address" varchar, "user_agent" varchar, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete cascade, foreign key("reviewed_by") references "users"("id") on delete set null)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS "account_deletion_requests_status_index" on "account_deletion_requests" ("status")');
            $pdo->exec('CREATE INDEX IF NOT EXISTS "account_deletion_requests_user_id_status_index" on "account_deletion_requests" ("user_id", "status")');
            $pdo = null;

            // Super Admin comes only from Vercel Environment Variables;
            // no credentials are committed in the seed dump. The user is
            // created-or-promoted on every cold start and the password
            // is reset whenever the env value changes, so the owner can
            // rotate it by editing SUPER_ADMIN_PASSWORD in Vercel and
            // redeploying.
            $adminName = getenv('SUPER_ADMIN_NAME') ?: 'Super Admin';
            $adminEmail = getenv('SUPER_ADMIN_EMAIL');
            $adminPassword = getenv('SUPER_ADMIN_PASSWORD');

            if ($adminEmail && $adminPassword) {
                $pdo = new PDO('sqlite:'.$sqlitePath);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                $stmt = $pdo->prepare('SELECT id, password FROM users WHERE email = ?');
                $stmt->execute([$adminEmail]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                $now = gmdate('Y-m-d H:i:s');

                if ($existing) {
                    $userId = (int) $existing['id'];
                    if (! password_verify($adminPassword, (string) $existing['password'])) {
                        $pdo->prepare(
                            'UPDATE users SET name = ?, password = ?, status = ?, email_verified_at = COALESCE(email_verified_at, ?), updated_at = ? WHERE id = ?'
                        )->execute([
                            $adminName,
                            password_hash($adminPassword, PASSWORD_BCRYPT),
                            'active',
                            $now,
                            $now,
                            $userId,
                        ]);
                    }
                } else {
                    $pdo->prepare(
                        'INSERT INTO users (name, email, email_verified_at, password, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $adminName,
                        $adminEmail,
                        $now,
                        password_hash($adminPassword, PASSWORD_BCRYPT),
                        'active',
                        $now,
                        $now,
                    ]);
                    $userId = (int) $pdo->lastInsertId();
                }

                $roleId = $pdo
                    ->query("SELECT id FROM roles WHERE name = 'Super Admin' AND guard_name = 'web'")
                    ->fetchColumn();

                if ($roleId) {
                    // Read first: an INSERT on every request takes a
                    // SQLite write lock and stalls concurrent requests
                    // on the same serverless instance.
                    $check = $pdo->prepare(
                        'SELECT COUNT(*) FROM model_has_roles WHERE role_id = ? AND model_type = ? AND model_id = ?'
                    );
                    $check->execute([(int) $roleId, 'App\\Models\\User', $userId]);
                    if ((int) $check->fetchColumn() === 0) {
                        $pdo->prepare(
                            'INSERT INTO model_has_roles (role_id, model_type, model_id) VALUES (?, ?, ?)'
                        )->execute([(int) $roleId, 'App\\Models\\User', $userId]);
                    }
                }

                // Release every statement/connection before Laravel
                // boots: a lingering PDOStatement keeps the SQLite
                // write lock for the whole request and stalls
                // Laravel's database session/cache writes.
                $stmt = null;
                $check = null;
                $existing = null;
                $pdo = null;
            }
        } catch (Throwable $e) {
            error_log('[parikshyamantra-vercel-fallback] '.$e->getMessage());
        }
    }
}

// Forward Vercel requests to Laravel's normal front controller.
require __DIR__.'/../public/index.php';
