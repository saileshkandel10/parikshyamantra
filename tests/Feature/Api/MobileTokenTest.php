<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use App\Models\User;
use App\Services\MobileToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Stateless signed mobile tokens: login must survive ephemeral
 * per-instance database reseeds (the auto-logout bug).
 */
class MobileTokenTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $password = 'secret-password'): User
    {
        $user = $this->makeUser(Roles::STUDENT);
        $user->forceFill(['password' => Hash::make($password)])->save();

        return $user;
    }

    public function test_login_token_survives_token_table_wipe(): void
    {
        $user = $this->student();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'secret-password', 'device_name' => 'android',
        ])->assertOk();
        $token = $login->json('data.token');
        $this->assertStringStartsWith('pm1.', $token);

        // Simulate hitting a fresh reseeded instance: no token rows.
        DB::table('personal_access_tokens')->delete();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.email', $user->email);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/dashboard')->assertOk();
    }

    public function test_tampered_and_expired_tokens_are_rejected(): void
    {
        $user = $this->student();
        $token = app(MobileToken::class)->issue($user, 'android');

        $tampered = substr($token, 0, -2).'xx';
        $this->withHeader('Authorization', 'Bearer '.$tampered)
            ->getJson('/api/v1/me')->assertUnauthorized();

        // Forge an expired but correctly-signed token.
        $this->travel(31)->days();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_suspended_user_token_is_rejected(): void
    {
        $user = $this->student();
        $token = app(MobileToken::class)->issue($user, 'android');
        $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_sanctum_token_still_works_as_fallback(): void
    {
        $user = $this->student();
        $token = $user->createToken('legacy')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/me')->assertOk();
    }
}
