<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Roles;
use App\Domain\Student\StudentAnalyticsService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\MobileToken;
use App\Support\PhoneNumber;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Signed-token auth for the Flutter student app (Sanctum fallback).
 *
 * Email verification policy (documented in docs/API.md): registration
 * sends the verification email exactly like the web flow and does NOT
 * auto-verify. Unverified users may log in and use the API (the web
 * portals still require `verified`); the user payload carries
 * `email_verified` so the app can prompt for verification.
 */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $email = strtolower(trim($data['email']));
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $this->recordHistory($request, $user, $email, false);

            return ApiPresenter::error('These credentials do not match our records.', 401, [
                'errors' => ['email' => ['These credentials do not match our records.']],
            ]);
        }

        if ($user->isSuspended()) {
            $this->recordHistory($request, $user, $email, false);

            return ApiPresenter::error('Your account has been suspended. Please contact support.', 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->recordHistory($request, $user, $email, true);

        return ApiPresenter::ok([
            'token' => $this->issueToken($user, $data['device_name']),
            'token_type' => 'Bearer',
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
                'nullable', 'string', 'max:20', Rule::unique('users', 'phone'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value && PhoneNumber::normalize($value) === null) {
                        $fail('Enter a valid Nepali mobile number (e.g. 98XXXXXXXX).');
                    }
                },
            ],
            'password' => ['required', 'confirmed', Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // Public registration ALWAYS creates a Student account only
        // (same rule as the web RegisteredUserController).
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'status' => User::STATUS_ACTIVE,
            ]);
            if (! \Spatie\Permission\Models\Role::where('name', Roles::STUDENT)->exists()) {
                (new RolePermissionSeeder)->run();
            }
            $user->assignRole(Roles::STUDENT);
            app(\App\Domain\Communication\NotificationDispatcher::class)->send($user, 'system', null,
                \App\Mail\BrandedMail::welcome($user->name));

            return $user;
        });

        event(new Registered($user)); // sends email verification (not auto-verified)

        return ApiPresenter::ok([
            'token' => $this->issueToken($user, $data['device_name'] ?? 'android-app'),
            'token_type' => 'Bearer',
            'user' => ApiPresenter::user($user->fresh()),
        ], 201);
    }

    /**
     * Request a password-reset link (same broker as the web flow).
     * Always returns the same generic response whether or not the
     * email belongs to an account, so it cannot be used to enumerate
     * registered emails. The reset itself happens on the web reset
     * page linked from the email.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        PasswordBroker::sendResetLink(['email' => strtolower(trim($data['email']))]);

        return ApiPresenter::ok([
            'message' => 'If an account exists for that email, we have sent a password reset link.',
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

    /**
     * Stateless signed token (see MobileToken): survives ephemeral
     * per-instance database reseeds that invalidated Sanctum rows and
     * auto-logged the app out right after login.
     */
    private function issueToken(User $user, string $deviceName): string
    {
        return app(MobileToken::class)->issue($user, $deviceName);
    }

    private function recordHistory(Request $request, ?User $user, string $email, bool $successful): void
    {
        LoginHistory::create([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'successful' => $successful,
            'logged_in_at' => $successful ? now() : null,
        ]);
    }
}
