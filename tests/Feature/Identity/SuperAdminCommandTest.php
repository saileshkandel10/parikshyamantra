<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_super_admin_idempotently(): void
    {
        $this->artisan('app:create-super-admin', [
            '--name' => 'Platform Owner',
            '--email' => 'owner@example.com',
            '--password' => 'StrongPass123!',
        ])->assertSuccessful();

        $user = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Roles::SUPER_ADMIN));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_logs', ['action' => 'super-admin.created']);

        // Re-running promotes/resets instead of duplicating.
        $this->artisan('app:create-super-admin', [
            '--name' => 'Platform Owner',
            '--email' => 'owner@example.com',
            '--password' => 'AnotherPass456!',
        ])->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue(Hash::check('AnotherPass456!', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'super-admin.promoted']);
    }

    public function test_command_promotes_existing_user(): void
    {
        $existing = $this->makeUser(Roles::STUDENT);

        $this->artisan('app:create-super-admin', [
            '--name' => $existing->name,
            '--email' => $existing->email,
            '--password' => 'StrongPass123!',
        ])->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue($existing->fresh()->hasRole(Roles::SUPER_ADMIN));
    }

    public function test_command_from_env_and_weak_password_refused(): void
    {
        config([
            'identity.super_admin.name' => 'Env Owner',
            'identity.super_admin.email' => 'env-owner@example.com',
            'identity.super_admin.password' => 'weak',
        ]);

        $this->artisan('app:create-super-admin', ['--from-env' => true])
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);

        config(['identity.super_admin.password' => 'StrongPass123!']);

        $this->artisan('app:create-super-admin', ['--from-env' => true])
            ->assertSuccessful();
        $this->assertTrue(
            User::where('email', 'env-owner@example.com')->firstOrFail()
                ->hasRole(Roles::SUPER_ADMIN)
        );
    }

    public function test_no_public_super_admin_registration_route(): void
    {
        $this->seedRoles();

        foreach (['/register/super-admin', '/admin/register', '/super-admin/register'] as $url) {
            $this->get($url)->assertNotFound();
        }

        // Public registration can never grant Super Admin, even if asked.
        $this->post('/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'Password1',
            'password_confirmation' => 'Password1',
            'terms' => true,
            'roles' => [Roles::SUPER_ADMIN],
        ]);

        $user = User::where('email', 'sneaky@example.com')->firstOrFail();
        $this->assertSame([Roles::STUDENT], $user->getRoleNames()->all());
    }
}
