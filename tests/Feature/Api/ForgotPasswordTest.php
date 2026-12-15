<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** POST /api/v1/auth/forgot-password — generic, non-enumerating. */
class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_known_email_sends_reset_link_with_generic_response(): void
    {
        Notification::fake();
        $user = $this->makeUser(Roles::STUDENT);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath(
                'data.message',
                'If an account exists for that email, we have sent a password reset link.'
            );

        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_unknown_email_gets_identical_generic_response(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath(
                'data.message',
                'If an account exists for that email, we have sent a password reset link.'
            );

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'nobody@example.com']);
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/forgot-password', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }
}
