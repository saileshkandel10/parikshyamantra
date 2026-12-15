<?php

namespace App\Services;

use App\Models\User;

/**
 * Stateless signed mobile tokens (HMAC-SHA256 with APP_KEY).
 *
 * Why: production currently runs on an ephemeral per-instance SQLite
 * database (Vercel /tmp, reseeded on cold start). A Sanctum token row
 * created on one instance does not exist on the next instance, so the
 * app was auto-logged-out immediately after login. A signed token
 * needs no server-side storage: any instance with the same APP_KEY
 * can verify it, and the user is re-loaded by email (stable across
 * reseeds, unlike numeric ids).
 *
 * Trade-off: no server-side revocation/blacklist until a permanent
 * database/Redis exists — logout discards the token on the client and
 * tokens expire after 30 days (remember-me)
 * or 1 day (short session). Suspended accounts are still rejected
 * on every request by the middleware + `active` guard.
 */
class MobileToken
{
    public const PREFIX = 'pm1';

    public const TTL_DAYS = 30;

    /** Issue a token; $ttlDays defaults to the 30-day remember-me TTL. */
    public function issue(User $user, string $deviceName, ?int $ttlDays = null): string
    {
        return $this->issueWithExpiry($user, $deviceName, $ttlDays)['token'];
    }

    /** @return array{token:string, expires_at:\Illuminate\Support\Carbon} */
    public function issueWithExpiry(User $user, string $deviceName, ?int $ttlDays = null): array
    {
        $expiresAt = now()->addDays(max(1, $ttlDays ?? self::TTL_DAYS));
        $payload = [
            'uid' => $user->id,
            'email' => strtolower($user->email),
            'dev' => $deviceName,
            'iat' => now()->timestamp,
            'exp' => $expiresAt->timestamp,
            'jti' => bin2hex(random_bytes(8)),
        ];
        $body = self::PREFIX.'.'.$this->b64url(json_encode($payload));

        return [
            'token' => $body.'.'.$this->b64url($this->sign($body)),
            'expires_at' => $expiresAt,
        ];
    }

    /** Returns the payload array when valid, null otherwise. */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return null;
        }
        [$prefix, $encoded, $signature] = $parts;
        $expected = $this->b64url($this->sign($prefix.'.'.$encoded));
        if (! hash_equals($expected, $signature)) {
            return null;
        }
        $payload = json_decode($this->b64urlDecode($encoded) ?: '', true);
        if (! is_array($payload) || empty($payload['email']) || empty($payload['exp'])) {
            return null;
        }
        if ((int) $payload['exp'] < now()->timestamp) {
            return null;
        }

        return $payload;
    }

    public static function isMobileToken(?string $token): bool
    {
        return $token !== null && str_starts_with($token, self::PREFIX.'.');
    }

    private function sign(string $body): string
    {
        return hash_hmac('sha256', $body, $this->key(), true);
    }

    private function key(): string
    {
        // Derive a purpose-specific key; APP_KEY itself is never exposed.
        return hash('sha256', 'parikshyamantra-mobile-token|'.(string) config('app.key'), true);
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
