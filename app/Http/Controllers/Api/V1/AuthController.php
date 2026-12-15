<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Roles;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\LoginHistory;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\MobileToken;
use App\Services\OtpService;
use App\Support\PhoneNumber;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Signed-token auth for the Flutter student app (Sanctum fallback).
 *
 * Mobile Phase 2: login by email OR Nepali mobile (`identifier`,
 * legacy `email` still accepted), remember-me token TTLs (30 days
 * vs 1-day short session), registration requires phone + terms and
 * emails a 6-digit OTP (verification_required; NOT auto-verified),
 * OTP verify/resend, and OTP-based password reset with a generic
 * non-enumerating forgot-password response. See docs/API.md.
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:identifier', 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'remember' => ['nullable', 'boolean'],
        ]);
        $identifier = trim((string) ($data['identifier'] ?? $data['email']));
        $user = OtpService::resolveUser($identifier);

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $this->recordHistory($request, $user, $identifier, false);
            $message = 'These credentials do not match our records.';

            return ApiPresenter::error($message, 401, [
                'errors' => ['identifier' => [$message], 'email' => [$message]],
            ]);
        }

        if ($user->isSuspended()) {
            $this->recordHistory($request, $user, $identifier, false);

            return ApiPresenter::error('Your account has been suspended. Please contact support.', 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->recordHistory($request, $user, $identifier, true);

        $ttlDays = ! empty($data['remember']) ? MobileToken::TTL_DAYS : 1;
        $issued = app(MobileToken::class)
            ->issueWithExpiry($user, $data['device_name'] ?? 'android-app', $ttlDays);

        return ApiPresenter::ok([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at']->toIso8601String(),
            'user' => ApiPresenter::user($user),
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => PhoneNumber::normalize($request->input('phone')) ?? $request->input('phone'),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => [
                'required', 'string', 'max:20', Rule::unique('users', 'phone'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value && PhoneNumber::normalize($value) === null) {
                        $fail('Enter a valid Nepali mobile number (e.g. 98XXXXXXXX).');
                    }
                },
            ],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms_accepted' => ['required', 'accepted'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Public registration ALWAYS creates a Student account only
        // (same rule as the web RegisteredUserController).
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Hash::make($data['password']),
                'status' => User::STATUS_ACTIVE,
                'preferred_language' => 'en',
                'onboarding_step' => 0,
                'terms_accepted_at' => now(),
            ]);
            if (! \Spatie\Permission\Models\Role::where('name', Roles::STUDENT)->exists()) {
                (new RolePermissionSeeder)->run();
            }
            $user->assignRole(Roles::STUDENT);
            app(\App\Domain\Communication\NotificationDispatcher::class)->send($user, 'system', null,
                \App\Mail\BrandedMail::welcome($user->name));

            return $user;
        });

        // Email verification OTP (not auto-verified; the web link flow
        // remains available from the website).
        $this->otp->send($user, OtpCode::PURPOSE_EMAIL_VERIFICATION);

        $issued = app(MobileToken::class)
            ->issueWithExpiry($user, $data['device_name'] ?? 'android-app', MobileToken::TTL_DAYS);

        return ApiPresenter::ok([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at']->toIso8601String(),
            'user' => ApiPresenter::user($user->fresh()),
            'verification_required' => true,
        ], 201);
    }

    /** Verify an OTP for the authenticated user (default: email). */
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10'],
            'purpose' => ['nullable', Rule::in([
                OtpCode::PURPOSE_EMAIL_VERIFICATION, OtpCode::PURPOSE_PASSWORD_RESET,
            ])],
        ]);
        $purpose = $data['purpose'] ?? OtpCode::PURPOSE_EMAIL_VERIFICATION;
        $user = $request->user();

        $result = $this->otp->verify($user, $purpose, $data['code']);
        if ($result !== 'ok') {
            return $this->otpError($result);
        }

        if ($purpose === OtpCode::PURPOSE_EMAIL_VERIFICATION && ! $user->hasVerifiedEmail()) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $payload = [
            'message' => $purpose === OtpCode::PURPOSE_EMAIL_VERIFICATION
                ? 'Email verified successfully.' : 'Code verified successfully.',
            'email_verified' => $user->fresh()->hasVerifiedEmail(),
            'user' => ApiPresenter::user($user->fresh()),
        ];
        if ($purpose === OtpCode::PURPOSE_PASSWORD_RESET) {
            $payload['reset_token'] = $this->otp->makeResetToken($user);
            $payload['expires_in_seconds'] = OtpService::RESET_TOKEN_TTL_SECONDS;
        }

        return ApiPresenter::ok($payload);
    }

    /** Resend an OTP (60s server cooldown + route throttle). */
    public function resendOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['nullable', Rule::in([
                OtpCode::PURPOSE_EMAIL_VERIFICATION, OtpCode::PURPOSE_PASSWORD_RESET,
            ])],
        ]);
        $purpose = $data['purpose'] ?? OtpCode::PURPOSE_EMAIL_VERIFICATION;
        $user = $request->user();

        if ($purpose === OtpCode::PURPOSE_EMAIL_VERIFICATION && $user->hasVerifiedEmail()) {
            return ApiPresenter::error('Your email is already verified.', 422, [
                'errors' => ['purpose' => ['Your email is already verified.']],
            ]);
        }

        $cooldown = $this->otp->resendCooldownRemaining($user, $purpose);
        if ($cooldown > 0) {
            return ApiPresenter::error(
                "Please wait {$cooldown} seconds before requesting a new code.", 429, [
                    'retry_after_seconds' => $cooldown,
                    'data' => ['retry_after_seconds' => $cooldown],
                ]);
        }

        $this->otp->send($user, $purpose);

        return ApiPresenter::ok([
            'message' => 'A new code has been sent to your email.',
            'expires_in_seconds' => OtpService::TTL_SECONDS,
            'resend_after_seconds' => OtpService::RESEND_COOLDOWN_SECONDS,
        ]);
    }

    /**
     * Request a password-reset OTP by identifier (email or mobile;
     * legacy {email} accepted). ALWAYS the same generic 200 whether
     * or not the account exists — no enumeration. A code is emailed
     * only when the account exists, is active, and the 60s cooldown
     * has passed.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:identifier', 'nullable', 'email', 'max:255'],
        ]);
        $identifier = trim((string) ($data['identifier'] ?? $data['email']));
        $user = OtpService::resolveUser($identifier);

        if ($user && ! $user->isSuspended()
            && $this->otp->resendCooldownRemaining($user, OtpCode::PURPOSE_PASSWORD_RESET) === 0) {
            $this->otp->send($user, OtpCode::PURPOSE_PASSWORD_RESET);
        }

        return ApiPresenter::ok([
            'message' => 'If an account exists for that identifier, we have sent a password reset code to its email.',
        ]);
    }

    /** Exchange a valid reset code for a signed reset token. */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10'],
        ]);
        $user = OtpService::resolveUser($data['identifier']);
        if (! $user) {
            return $this->otpError('invalid');
        }

        $result = $this->otp->verify($user, OtpCode::PURPOSE_PASSWORD_RESET, $data['code']);
        if ($result !== 'ok') {
            return $this->otpError($result);
        }

        return ApiPresenter::ok([
            'reset_token' => $this->otp->makeResetToken($user),
            'expires_in_seconds' => OtpService::RESET_TOKEN_TTL_SECONDS,
        ]);
    }

    /**
     * Reset the password with {identifier, reset_token} (from
     * verify-reset-code) or directly with {identifier, code}.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'reset_token' => ['nullable', 'string', 'max:1000'],
            'code' => ['nullable', 'string', 'max:10'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        if (empty($data['reset_token']) && empty($data['code'])) {
            return ApiPresenter::error('A reset token or code is required.', 422, [
                'errors' => ['reset_token' => ['A reset token or code is required.']],
            ]);
        }

        $user = OtpService::resolveUser($data['identifier']);
        if (! $user) {
            return ApiPresenter::error('This password reset token is invalid or has expired.', 422, [
                'errors' => ['reset_token' => ['This password reset token is invalid or has expired.']],
            ]);
        }

        if (! empty($data['reset_token'])) {
            if (! $this->otp->verifyResetToken($user, $data['reset_token'])) {
                return ApiPresenter::error('This password reset token is invalid or has expired.', 422, [
                    'errors' => ['reset_token' => ['This password reset token is invalid or has expired.']],
                ]);
            }
        } else {
            $result = $this->otp->verify($user, OtpCode::PURPOSE_PASSWORD_RESET, $data['code']);
            if ($result !== 'ok') {
                return $this->otpError($result);
            }
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();
        $this->otp->invalidateAll($user, OtpCode::PURPOSE_PASSWORD_RESET);

        return ApiPresenter::ok([
            'message' => 'Your password has been reset. Please log in with your new password.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Signed mobile tokens are stateless: no server blacklist until
        // a permanent database/Redis exists — the client discards the
        // token. Legacy Sanctum tokens are still revoked here.
        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return ApiPresenter::ok(['logged_out' => true]);
    }

    public function me(Request $request, StudentAnalyticsService $analytics): JsonResponse
    {
        $user = $request->user();

        return ApiPresenter::ok(array_merge(ApiPresenter::user($user), [
            'stats' => ApiPresenter::stats($analytics->summary($user)),
            'unread_notifications' => $user->unreadNotifications()->count(),
        ]));
    }

    private function otpError(string $result): JsonResponse
    {
        return match ($result) {
            'expired' => ApiPresenter::error('This code has expired. Please request a new code.', 422, [
                'errors' => ['code' => ['This code has expired. Please request a new code.']],
            ]),
            'attempts_exceeded' => ApiPresenter::error(
                'Too many incorrect attempts. Please request a new code.', 429, [
                    'errors' => ['code' => ['Too many incorrect attempts. Please request a new code.']],
                ]),
            default => ApiPresenter::error('The code you entered is incorrect.', 422, [
                'errors' => ['code' => ['The code you entered is incorrect.']],
            ]),
        };
    }

    private function recordHistory(Request $request, ?User $user, string $identifier, bool $successful): void
    {
        LoginHistory::create([
            'user_id' => $user?->id,
            'email' => Str::limit($identifier, 255, ''),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'successful' => $successful,
            'logged_in_at' => $successful ? now() : null,
        ]);
    }
}
