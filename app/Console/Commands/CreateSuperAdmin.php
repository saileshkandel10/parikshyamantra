<?php

namespace App\Console\Commands;

use App\Domain\Identity\Roles;
use App\Models\User;
use App\Services\AuditLogger;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Secure Super Admin bootstrap. There is deliberately NO public Super
 * Admin registration page.
 *
 *   php artisan app:create-super-admin            (interactive, hidden password)
 *   php artisan app:create-super-admin --from-env (SUPER_ADMIN_* env vars)
 *
 * Idempotent: an existing user with the same email is promoted (and the
 * password reset to the supplied one) instead of duplicated.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'app:create-super-admin
        {--from-env : Read SUPER_ADMIN_NAME / SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD from the environment}
        {--name= : Super Admin name (non-interactive)}
        {--email= : Super Admin email (non-interactive)}
        {--password= : Super Admin password (non-interactive; prefer --from-env or interactive)}';

    protected $description = 'Create or promote the initial Super Admin account (idempotent)';

    public function handle(AuditLogger $audit): int
    {
        if ($this->option('from-env')) {
            $name = config('identity.super_admin.name');
            $email = config('identity.super_admin.email');
            $password = config('identity.super_admin.password');
        } else {
            $name = $this->option('name') ?: $this->ask('Super Admin name');
            $email = $this->option('email') ?: $this->ask('Super Admin email');
            $password = $this->option('password') ?: $this->secret('Super Admin password (min 12 chars, mixed case, number, symbol)');

            if (! $this->option('password') && $password !== $this->secret('Confirm password')) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        // Roles/permissions must exist before assignment.
        (new RolePermissionSeeder)->run();

        $user = User::firstOrNew(['email' => $email]);
        $existed = $user->exists;

        $user->forceFill([
            'name' => $name,
            'password' => Hash::make($password),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'status' => User::STATUS_ACTIVE,
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        $user->assignRole(Roles::SUPER_ADMIN);

        $audit->log(
            $existed ? 'super-admin.promoted' : 'super-admin.created',
            $user,
            $user,
            null,
            ['email' => $user->email, 'via' => $this->option('from-env') ? 'env' : 'command'],
        );

        $this->info(($existed ? 'Promoted existing user' : 'Created Super Admin').": {$user->email}");

        return self::SUCCESS;
    }
}
