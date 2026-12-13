<?php

namespace App\Services;

use App\Models\MobileOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Mobile OTP issue/verification.
 *
 * Codes are 6 digits, stored hashed, expire after the configured minutes,
 * allow a bounded number of attempts, and are single-use. Issuing a new
 * code invalidates previous unconsumed codes. Delivery goes through the
 * configured SMS driver; the default "log" driver writes the code to the
 * application log for LOCAL development only. Codes are never returned
 * in an HTTP response.
 */
class MobileOtpService
{
    public function send(User $user): void
    {
        if (! $user->phone) {
            throw ValidationException::withMessages([
                'phone' => 'Add a mobile number to your profile before requesting a verification code.',
            ]);
        }

        // Invalidate any outstanding codes for this user.
        MobileOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);

        MobileOtp::create([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) config('identity.sms.otp_expiry_minutes', 10)),
            'attempts' => 0,
        ]);

        $this->deliver($user->phone, $code);
    }

    public function verify(User $user, string $code): bool
    {
        $otp = MobileOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->phone !== $user->phone) {
            return false;
        }

        if ($otp->expires_at->isPast()) {
            $otp->update(['consumed_at' => now()]);

            return false;
        }

        $maxAttempts = (int) config('identity.sms.otp_max_attempts', 5);

        if ($otp->attempts >= $maxAttempts) {
            $otp->update(['consumed_at' => now()]);

            return false;
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            if ($otp->attempts + 1 >= $maxAttempts) {
                $otp->update(['consumed_at' => now()]);
            }

            return false;
        }

        $otp->update(['consumed_at' => now()]);
        $user->forceFill(['phone_verified_at' => now()])->save();

        return true;
    }

    private function deliver(string $phone, string $code): void
    {
        $driver = (string) config('identity.sms.driver', 'log');

        if ($driver === 'log') {
            // LOCAL DEVELOPMENT ONLY. Production must configure a real
            // SMS gateway (SMS_DRIVER) — see docs/IDENTITY.md.
            Log::info('[SMS log driver] Mobile verification code', [
                'phone' => $phone,
                'code' => $code,
            ]);

            return;
        }

        // A real gateway integration is added when credentials are
        // provided; until then fail loudly instead of silently dropping.
        Log::error('SMS driver is configured but no gateway integration exists yet.', [
            'driver' => $driver,
            'phone' => $phone,
        ]);

        throw ValidationException::withMessages([
            'phone' => 'SMS delivery is not configured yet. Please contact support.',
        ]);
    }
}
