<?php

namespace App\Services;

use App\Mail\BrandedMail;
use App\Models\OtpCode;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Email OTP codes for the mobile app (verification + password reset).
 *
 * Codes are 6 digits, stored only as Hash::make hashes, valid 10
 * minutes, max 5 verification attempts, 60-second resend cooldown;
 * issuing a new code invalidates the previous one. Delivery is by
 * email through BrandedMail — the plaintext code exists only in the
 * mail body sent to the user, never in API responses or app logs.
 * Until production SMTP is configured the mailer is the log driver,
 * so codes cannot actually reach users (docs/API.md).
 */
class OtpService
{
    public const TTL_SECONDS = 600;          // 10 minutes
    public const MAX_ATTEMPTS = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const RESET_TOKEN_TTL_SECONDS = 900; // 15 minutes

    /** Resolve a login/forgot identifier: email or Nepali mobile. */
    public static function resolveUser(?string $identifier): ?User
    {
        $identifier = trim((string) $identifier);
        if ($identifier === '') {
            return null;
        }
        if (str_contains($identifier, '@')) {
            return User::where('email', strtolower($identifier))->first();
        }
        $phone = PhoneNumber::normalize($identifier);

        return $phone ? User::where('phone', $phone)->first() : null;
    }

    /** Issue a fresh code (invalidating previous) and email it. */
    public function send(User $user, string $purpose): void
    {
        $code = $this->issue($user, $purpose);
        try {
            Mail::to($user->email)->send(BrandedMail::otp($user->name, $code, $purpose));
        } catch (\Throwable $e) {
            // Never log the code; delivery failure must not break the
            // calling flow (register/forgot stay generic/successful).
            Log::warning('OTP email delivery failed', [
                'purpose' => $purpose,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Create the hashed code row; returns plaintext for delivery only. */
    public function issue(User $user, string $purpose): string
    {
        OtpCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        OtpCode::create([
            'user_id' => $user->id,
            'identifier' => strtolower($user->email),
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
        ]);

        return $code;
    }

    /** Seconds until a resend is allowed (0 = allowed now). */
    public function resendCooldownRemaining(User $user, string $purpose): int
    {
        $latest = OtpCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->latest('id')->first();
        if (! $latest) {
            return 0;
        }
        $elapsed = (int) $latest->created_at->diffInSeconds(now());

        return max(0, self::RESEND_COOLDOWN_SECONDS - $elapsed);
    }

    /**
     * Verify a code. Returns one of:
     * ok | invalid | expired | attempts_exceeded
     * A successful verify consumes the code.
     */
    public function verify(User $user, string $purpose, string $code): string
    {
        $otp = OtpCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->latest('id')->first();

        if (! $otp || $otp->consumed_at !== null) {
            return 'invalid';
        }
        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            return 'attempts_exceeded';
        }
        if ($otp->expires_at->isPast()) {
            return 'expired';
        }
        if (! Hash::check(trim($code), $otp->code_hash)) {
            $otp->increment('attempts');

            return 'invalid';
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return 'ok';
    }

    public function invalidateAll(User $user, string $purpose): void
    {
        OtpCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    // ------------------------------------------- signed reset token
    // Stateless HMAC token (same APP_KEY approach as MobileToken) so
    // it survives ephemeral-instance reseeds. It embeds a fingerprint
    // of the current password hash: once the password changes the
    // token can never be replayed.

    public function makeResetToken(User $user): string
    {
        $payload = [
            'email' => strtolower($user->email),
            'purpose' => OtpCode::PURPOSE_PASSWORD_RESET,
            'fp' => $this->passwordFingerprint($user),
            'exp' => now()->addSeconds(self::RESET_TOKEN_TTL_SECONDS)->timestamp,
        ];
        $body = 'pmr1.'.$this->b64url(json_encode($payload));

        return $body.'.'.$this->b64url($this->sign($body));
    }

    public function verifyResetToken(User $user, string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== 'pmr1') {
            return false;
        }
        [$prefix, $encoded, $signature] = $parts;
        if (! hash_equals($this->b64url($this->sign($prefix.'.'.$encoded)), $signature)) {
            return false;
        }
        $payload = json_decode($this->b64urlDecode($encoded) ?: '', true);
        if (! is_array($payload)
            || ($payload['purpose'] ?? null) !== OtpCode::PURPOSE_PASSWORD_RESET
            || strtolower((string) ($payload['email'] ?? '')) !== strtolower($user->email)
            || (int) ($payload['exp'] ?? 0) < now()->timestamp) {
            return false;
        }

        return hash_equals($this->passwordFingerprint($user), (string) ($payload['fp'] ?? ''));
    }

    private function passwordFingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->password, $this->key());
    }

    private function sign(string $body): string
    {
        return hash_hmac('sha256', $body, $this->key(), true);
    }

    private function key(): string
    {
        return hash('sha256', 'parikshyamantra-password-reset|'.(string) config('app.key'), true);
    }

    private function b64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function b64urlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
