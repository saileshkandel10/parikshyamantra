<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use App\Mail\BrandedMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * POST /api/v1/auth/forgot-password — Mobile Phase 2 OTP flow.
 * Generic, non-enumerating; a reset code is emailed only when the
 * account exists (legacy {email} body still accepted).
 */
class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'If an account exists for that identifier, we have sent a password reset code to its email.';

    public function test_known_email_sends_reset_code_with_generic_response(): void
    {
        Mail::fake();
        $user = $this->makeUser(Roles::STUDENT);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('data.message', self::GENERIC);

        Mail::assertQueued(BrandedMail::class,
            fn (BrandedMail $m) => $m->template === 'otp_password_reset' && $m->otpCode !== null);
        $this->assertDatabaseHas('otp_codes', [
            'user_id' => $user->id, 'purpose' => 'password_reset',
        ]);
    }

    public function test_unknown_email_gets_identical_generic_response(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath('data.message', self::GENERIC);

        Mail::assertNothingQueued();
        $this->assertDatabaseMissing('otp_codes', ['identifier' => 'nobody@example.com']);
    }

    public function test_invalid_legacy_email_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/auth/forgot-password', [])
            ->assertUnprocessable();
    }
}
