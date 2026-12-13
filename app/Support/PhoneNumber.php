<?php

namespace App\Support;

/**
 * Nepali mobile number normalization/validation.
 * Accepts +97798XXXXXXXX, 97798XXXXXXXX, 098XXXXXXXX, 98XXXXXXXX (also 97…),
 * with optional spaces/dashes. Stored canonically as +977XXXXXXXXXX.
 */
final class PhoneNumber
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $digits = preg_replace('/[^\d+]/', '', trim($value));

        if (str_starts_with($digits, '+977')) {
            $local = substr($digits, 4);
        } elseif (str_starts_with($digits, '977') && strlen($digits) === 13) {
            $local = substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $local = substr($digits, 1);
        } else {
            $local = ltrim($digits, '+');
        }

        return preg_match('/^9[678]\d{8}$/', $local) === 1 ? '+977'.$local : null;
    }

    public static function isValid(?string $value): bool
    {
        return $value === null || trim((string) $value) === '' || self::normalize($value) !== null;
    }
}
