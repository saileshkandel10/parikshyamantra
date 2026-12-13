<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Roles;
use App\Models\LoginHistory;
use App\Models\MobileOtp;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_student_only_and_sends_verification(): void
    {
        Notification::fake();
        $this->seedRoles();

        $response = $this->post('/register', [
            'name' => 'Sita Sharma',
            'email' => 'Sita@Example.com',
            'phone' => '9812345678',
            'password' => 'Password1',
            'password_confirmation' => 'Password1',
            'terms' => true,
        ]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertAuthenticated();

        $user = User::where('email', 'sita@example.com')->firstOrFail();
        $this->assertSame([Roles::STUDENT], $user->getRoleNames()->all());
        $this->assertSame('+9779812345678', $user->phone);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_rejects_invalid_phone_and_missing_terms(): void
    {
        $this->seedRoles();

        $this->post('/register', [
            'name' => 'Test',
            'email' => 'test@example.com',
            'phone' => '12345',
            'password' => 'Password1',
            'password_confirmation' => 'Password1',
        ])->assertSessionHasErrors(['phone', 'terms']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_logout_and_history(): void
    {
        $user = $this->makeUser(Roles::STUDENT);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => true,
        ]);

        $this->post('/logout')->assertRedirect(route('public.home'));
        $this->assertGuest();
        $this->assertNotNull(
            LoginHistory::where('user_id', $user->id)->first()->logged_out_at
        );
    }

    public function test_failed_login_is_recorded_and_rejected(): void
    {
        $user = $this->makeUser(Roles::STUDENT);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'successful' => false,
        ]);
    }

    public function test_suspended_user_cannot_login(): void
    {
        $this->seedRoles();
        $user = User::factory()->suspended()->withRoles(Roles::STUDENT)->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_suspended_user_with_session_is_logged_out(): void
    {
        $this->seedRoles();
        $user = User::factory()->suspended()->withRoles(Roles::STUDENT)->create();

        $this->actingAs($user)
            ->get('/student')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_email_verification_flow_and_portal_gate(): void
    {
        Notification::fake();
        $this->seedRoles();
        $user = User::factory()->unverified()->withRoles(Roles::STUDENT)->create();

        // Unverified: portal redirects to verification notice, profile ok.
        $this->actingAs($user)->get('/student')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get('/profile')->assertOk();

        // Resend works.
        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmail::class);

        // Signed link verifies and lands on the portal.
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('student.dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user)->get('/student')->assertOk();
    }

    public function test_mobile_otp_verify_wrong_and_expired_codes(): void
    {
        $this->seedRoles();
        $user = User::factory()->withPhone(verified: false)->withRoles(Roles::STUDENT)->create();

        // Requesting a code stores it hashed and never returns it.
        $response = $this->actingAs($user)->post(route('mobile.verification.send'));
        $response->assertSessionHas('success');
        $otp = MobileOtp::where('user_id', $user->id)->firstOrFail();
        $this->assertNotSame('', $otp->code_hash);
        $response->assertDontSee($otp->code_hash);

        // Wrong code rejected.
        $this->actingAs($user)
            ->post(route('mobile.verification.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->phone_verified_at);

        // Known code verifies.
        MobileOtp::create([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);
        // Invalidate the earlier random code so the known one is latest-used.
        $otp->update(['consumed_at' => now()]);

        $this->actingAs($user)
            ->post(route('mobile.verification.verify'), ['code' => '123456'])
            ->assertRedirect(route('profile.show'));
        $this->assertNotNull($user->fresh()->phone_verified_at);

        // Expired code rejected for a second user.
        $other = User::factory()->withPhone(verified: false)->withRoles(Roles::STUDENT)->create();
        MobileOtp::create([
            'user_id' => $other->id,
            'phone' => $other->phone,
            'code_hash' => Hash::make('654321'),
            'expires_at' => now()->subMinute(),
        ]);
        $this->actingAs($other)
            ->post(route('mobile.verification.verify'), ['code' => '654321'])
            ->assertSessionHasErrors('code');
        $this->assertNull($other->fresh()->phone_verified_at);
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $user = $this->makeUser(Roles::STUDENT);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword'));

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword2',
            'password_confirmation' => 'NewPassword2',
        ])->assertRedirect(route('login'));

        $this->post('/login', ['email' => $user->email, 'password' => 'NewPassword2'])
            ->assertRedirect(route('student.dashboard'));
    }

    public function test_profile_update_email_change_requires_reverification(): void
    {
        Notification::fake();
        $user = $this->makeUser(Roles::STUDENT);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Renamed User',
            'email' => 'renamed@example.com',
            'phone' => '9851234567',
        ])->assertRedirect(route('verification.notice'));

        $user->refresh();
        $this->assertSame('Renamed User', $user->name);
        $this->assertSame('+9779851234567', $user->phone);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->phone_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_password_change_revokes_other_sessions(): void
    {
        $user = $this->makeUser(Roles::STUDENT);

        DB::table('sessions')->insert([
            ['id' => 'other-session-1', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
                'user_agent' => 'Other device', 'payload' => 'x', 'last_activity' => now()->timestamp],
            ['id' => 'other-session-2', 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
                'user_agent' => 'Third device', 'payload' => 'x', 'last_activity' => now()->timestamp],
        ]);

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'ChangedPass3',
            'password_confirmation' => 'ChangedPass3',
        ])->assertSessionHas('success');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session-1']);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session-2']);
        $this->assertTrue(Hash::check('ChangedPass3', $user->fresh()->password));
    }

    public function test_session_list_and_revoke(): void
    {
        $user = $this->makeUser(Roles::STUDENT);

        DB::table('sessions')->insert([
            'id' => 'revocable-session', 'user_id' => $user->id, 'ip_address' => '10.0.0.5',
            'user_agent' => 'Other browser', 'payload' => 'x', 'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($user)->get(route('profile.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Show')
                ->has('sessions')
                ->has('loginHistory.data'));

        $this->actingAs($user)
            ->delete(route('profile.sessions.destroy', 'revocable-session'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('sessions', ['id' => 'revocable-session']);
    }

    public function test_api_user_returns_roles_permissions_and_portals(): void
    {
        $user = $this->makeUser(Roles::STUDENT, Roles::EXTERNAL_TEACHER);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email)
            ->assertJsonFragment(['roles' => [Roles::STUDENT, Roles::EXTERNAL_TEACHER]])
            ->assertJsonStructure(['permissions', 'portals']);
    }
}
