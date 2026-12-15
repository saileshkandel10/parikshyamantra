<?php

namespace Tests\Feature\Api;

use App\Domain\Identity\Roles;
use App\Mail\BrandedMail;
use App\Models\ExaminationCategory;
use App\Models\User;
use App\Services\MobileToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Mobile Phase 2: auth OTP, profile, goals, preferences, onboarding. */
class MobileAuthOnboardingPhase2Test extends TestCase
{
    use RefreshDatabase;

    private function lastOtpCode(): string
    {
        $mailables = Mail::queued(BrandedMail::class)
            ->filter(fn (BrandedMail $m) => $m->otpCode !== null);
        $this->assertNotEmpty($mailables, 'Expected an OTP email to be sent.');

        return $mailables->last()->otpCode;
    }

    private function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Phase Two Student',
            'email' => 'phase2@example.com',
            'phone' => '9812345678',
            'password' => 'Password1',
            'password_confirmation' => 'Password1',
            'terms_accepted' => true,
            'device_name' => 'pixel',
        ], $overrides);
    }

    private function authHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer '.app(MobileToken::class)->issue($user, 'test')];
    }

    public function test_register_requires_terms_and_rejects_duplicates(): void
    {
        Mail::fake();
        $this->seedRoles();

        $this->postJson('/api/v1/auth/register', $this->registerPayload(['terms_accepted' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('terms_accepted');
        $this->postJson('/api/v1/auth/register', $this->registerPayload([
            'password' => 'weak', 'password_confirmation' => 'weak',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');

        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertCreated()
            ->assertJsonPath('data.verification_required', true)
            ->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.onboarding_completed', false)
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user']]);

        $user = User::where('email', 'phase2@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame('+9779812345678', $user->phone);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->lastOtpCode());
        // Plaintext code is never stored.
        $this->assertDatabaseMissing('otp_codes', ['code_hash' => $this->lastOtpCode()]);

        $this->postJson('/api/v1/auth/register', $this->registerPayload(['phone' => '9801234567']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['email' => 'other@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_otp_verify_wrong_resend_cooldown_and_success(): void
    {
        Mail::fake();
        $this->seedRoles();
        $token = $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertCreated()->json('data.token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $code = $this->lastOtpCode();

        // Immediate resend hits the 60s server cooldown.
        $this->withHeaders($headers)->postJson('/api/v1/auth/resend-otp', ['purpose' => 'email_verification'])
            ->assertStatus(429)->assertJsonStructure(['retry_after_seconds']);

        $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $this->wrongCode($code)])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->travel(61)->seconds();
        $this->withHeaders($headers)->postJson('/api/v1/auth/resend-otp', ['purpose' => 'email_verification'])
            ->assertOk()
            ->assertJsonPath('data.expires_in_seconds', 600)
            ->assertJsonPath('data.resend_after_seconds', 60);
        $newCode = $this->lastOtpCode();

        // Previous code was invalidated by the resend.
        if ($newCode !== $code) {
            $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $code])
                ->assertUnprocessable()->assertJsonValidationErrors('code');
        }

        $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $newCode])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.user.email_verified', true);
        $this->assertNotNull(User::where('email', 'phase2@example.com')->first()->email_verified_at);
    }

    public function test_otp_expired_and_attempts_exceeded(): void
    {
        Mail::fake();
        $this->seedRoles();
        $token = $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertCreated()->json('data.token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $code = $this->lastOtpCode();

        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $this->wrongCode($code)])
                ->assertUnprocessable();
        }
        // Sixth attempt — even with the correct code — is refused.
        $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $code])
            ->assertStatus(429);

        // Fresh code, then let it expire.
        $this->travel(61)->seconds();
        $this->withHeaders($headers)->postJson('/api/v1/auth/resend-otp', [])
            ->assertOk();
        $fresh = $this->lastOtpCode();
        $this->travel(11)->minutes();
        $this->withHeaders($headers)->postJson('/api/v1/auth/verify-otp', ['code' => $fresh])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'This code has expired. Please request a new code.');
    }

    public function test_login_by_mobile_remember_ttl_and_suspended(): void
    {
        $user = $this->makeUser(Roles::STUDENT);
        $user->forceFill([
            'phone' => '+9779812345678',
            'password' => Hash::make('Password1'),
        ])->save();

        $short = $this->postJson('/api/v1/auth/login', [
            'identifier' => '9812345678', 'password' => 'Password1', 'device_name' => 'pixel',
        ])->assertOk()->assertJsonPath('data.user.id', $user->id);
        $shortDays = now()->diffInDays(Carbon::parse($short->json('data.expires_at')), true);
        $this->assertEqualsWithDelta(1, $shortDays, 0.1);

        $long = $this->postJson('/api/v1/auth/login', [
            'identifier' => '+977 9812345678', 'password' => 'Password1',
            'device_name' => 'pixel', 'remember' => true,
        ])->assertOk();
        $longDays = now()->diffInDays(Carbon::parse($long->json('data.expires_at')), true);
        $this->assertEqualsWithDelta(30, $longDays, 0.1);

        // Legacy email field still works.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => 'Password1', 'device_name' => 'pixel',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'identifier' => '9812345678', 'password' => 'wrong', 'device_name' => 'pixel',
        ])->assertStatus(401)->assertJsonStructure(['errors' => ['identifier']]);

        $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email, 'password' => 'Password1', 'device_name' => 'pixel',
        ])->assertStatus(403);
    }

    public function test_forgot_verify_reset_flow_and_expired_token(): void
    {
        Mail::fake();
        $user = $this->makeUser(Roles::STUDENT);
        $user->forceFill(['password' => Hash::make('Password1')])->save();

        $generic = 'If an account exists for that identifier, we have sent a password reset code to its email.';
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'nobody@example.com'])
            ->assertOk()->assertJsonPath('data.message', $generic);
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $user->email])
            ->assertOk()->assertJsonPath('data.message', $generic);
        $code = $this->lastOtpCode();

        $this->postJson('/api/v1/auth/verify-reset-code', [
            'identifier' => $user->email, 'code' => $this->wrongCode($code),
        ])->assertUnprocessable()->assertJsonValidationErrors('code');

        $resetToken = $this->postJson('/api/v1/auth/verify-reset-code', [
            'identifier' => $user->email, 'code' => $code,
        ])->assertOk()
            ->assertJsonPath('data.expires_in_seconds', 900)
            ->json('data.reset_token');

        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $user->email, 'reset_token' => $resetToken,
            'password' => 'NewPassword2', 'password_confirmation' => 'NewPassword2',
        ])->assertOk()->assertJsonStructure(['data' => ['message']]);

        // Token cannot be replayed after the password changed.
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $user->email, 'reset_token' => $resetToken,
            'password' => 'AnotherPass3', 'password_confirmation' => 'AnotherPass3',
        ])->assertUnprocessable()->assertJsonValidationErrors('reset_token');

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email, 'password' => 'NewPassword2', 'device_name' => 'pixel',
        ])->assertOk();

        // Expired reset token is refused; direct code reset works.
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $code2 = $this->lastOtpCode();
        $token2 = $this->postJson('/api/v1/auth/verify-reset-code', [
            'identifier' => $user->email, 'code' => $code2,
        ])->assertOk()->json('data.reset_token');
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $user->email, 'reset_token' => $token2,
            'password' => 'FinalPass4', 'password_confirmation' => 'FinalPass4',
        ])->assertUnprocessable()->assertJsonValidationErrors('reset_token');

        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => $user->email])->assertOk();
        $code3 = $this->lastOtpCode();
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $user->email, 'code' => $code3,
            'password' => 'FinalPass4', 'password_confirmation' => 'FinalPass4',
        ])->assertOk();
        $this->assertTrue(Hash::check('FinalPass4', $user->fresh()->password));
    }

    public function test_profile_categories_goals_preferences_onboarding_and_photo(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(Roles::STUDENT);
        $other = $this->makeUser(Roles::STUDENT);
        $other->forceFill(['phone' => '+9779801234567'])->save();
        $headers = $this->authHeaders($user);

        $catA = ExaminationCategory::factory()->create(['name_en' => 'Loksewa', 'sort_order' => 2, 'icon' => 'briefcase']);
        $catB = ExaminationCategory::factory()->create(['name_en' => 'Banking', 'sort_order' => 1]);
        ExaminationCategory::factory()->create(['parent_id' => $catA->id, 'name_en' => 'Child']);
        ExaminationCategory::factory()->inactive()->create(['name_en' => 'Hidden']);

        $this->withHeaders($headers)->getJson('/api/v1/profile')->assertOk()
            ->assertJsonPath('data.onboarding_completed', false)
            ->assertJsonStructure(['data' => ['user', 'profile', 'examination_goals', 'preferences']]);

        $this->withHeaders($headers)->putJson('/api/v1/profile', [
            'name' => 'Updated Name', 'phone' => '9812345678',
            'date_of_birth' => '2000-01-15', 'gender' => 'female',
            'province' => 'Bagmati', 'district' => 'Kathmandu',
            'municipality' => 'Kathmandu Metropolitan City',
            'education_level' => 'bachelor', 'current_qualification' => 'BBS',
            'academic_background' => 'Management', 'institution_name' => 'TU',
            'graduation_year' => 2024, 'preferred_language' => 'ne',
            'daily_study_target_minutes' => 90,
            'preferred_subjects' => ['GK', 'English'],
            'notification_preferences' => ['email' => true, 'push' => false],
            'preparation_level' => 'intermediate', 'onboarding_step' => 3,
        ])->assertOk()
            ->assertJsonPath('data.profile.province', 'Bagmati')
            ->assertJsonPath('data.profile.preferred_language', 'ne')
            ->assertJsonPath('data.preferences.daily_study_target_minutes', 90)
            ->assertJsonPath('data.preferences.preferred_subjects.0', 'GK')
            ->assertJsonPath('data.onboarding_step', 3);

        $this->withHeaders($headers)->putJson('/api/v1/profile', ['gender' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('gender');
        $this->withHeaders($headers)->putJson('/api/v1/profile', ['preferred_language' => 'fr'])
            ->assertUnprocessable()->assertJsonValidationErrors('preferred_language');
        $this->withHeaders($headers)->putJson('/api/v1/profile', ['phone' => '9801234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->withHeaders($headers)->putJson('/api/v1/student/preferences', [
            'preferred_language' => 'hi', 'daily_study_target_minutes' => 45,
            'preparation_level' => 'advanced',
        ])->assertOk()
            ->assertJsonPath('data.preferences.preferred_language', 'hi')
            ->assertJsonPath('data.preferences.daily_study_target_minutes', 45)
            ->assertJsonPath('data.preferences.preparation_level', 'advanced');

        // Categories: active top-level only, ordered by sort_order.
        $this->withHeaders($headers)->getJson('/api/v1/examination-categories')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $catB->id)
            ->assertJsonPath('data.1.icon', 'briefcase')
            ->assertJsonStructure(['data' => [['id', 'name', 'name_ne', 'slug', 'icon']]]);

        $this->withHeaders($headers)->postJson('/api/v1/student/examination-goals', [
            'category_ids' => [$catA->id, $catB->id],
        ])->assertOk()->assertJsonPath('data.examination_goals', [$catA->id, $catB->id]);
        $this->withHeaders($headers)->getJson('/api/v1/profile')->assertOk()
            ->assertJsonPath('data.examination_goals', [$catA->id, $catB->id]);

        // Re-sync replaces the selection; invalid ids are rejected.
        $this->withHeaders($headers)->postJson('/api/v1/student/examination-goals', [
            'category_ids' => [$catB->id],
        ])->assertOk()->assertJsonPath('data.examination_goals', [$catB->id]);
        $this->withHeaders($headers)->postJson('/api/v1/student/examination-goals', [
            'category_ids' => [999999],
        ])->assertUnprocessable()->assertJsonValidationErrors('category_ids.0');

        $this->withHeaders($headers)->getJson('/api/v1/student/onboarding')->assertOk()
            ->assertJsonPath('data.onboarding_completed', false)
            ->assertJsonPath('data.examination_goals', [$catB->id]);
        $this->withHeaders($headers)->postJson('/api/v1/student/onboarding/complete')->assertOk()
            ->assertJsonPath('data.onboarding_completed', true)
            ->assertJsonPath('data.user.onboarding_completed', true);
        $this->withHeaders($headers)->getJson('/api/v1/student/onboarding')->assertOk()
            ->assertJsonPath('data.onboarding_completed', true);

        // Photo: valid image stored; wrong type and oversize rejected.
        $this->withHeaders($headers)->post('/api/v1/profile/photo', [
            'photo' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonStructure(['data' => ['avatar_url', 'user']]);
        $this->assertNotNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertExists($user->fresh()->avatar_path);

        $this->withHeaders($headers)->post('/api/v1/profile/photo', [
            'photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('photo');
        $this->withHeaders($headers)->post('/api/v1/profile/photo', [
            'photo' => UploadedFile::fake()->image('big.jpg')->size(3000),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('photo');
    }
}
