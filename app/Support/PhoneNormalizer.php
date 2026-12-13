<?php

declare(strict_types=1);

namespace App\Support;

class PhoneNormalizer
{
    /**
     * Normalize a phone number to international WhatsApp format (628xxxxxxxxx).
     * Returns null when empty, non-numeric, or outside 10-15 digits.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = (string) preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        $length = strlen($digits);
        if ($length < 10 || $length > 15) {
            return null;
        }

        return $digits;
    }

    /**
     * Determine whether the given phone number is valid for a wa.me link.
     */
    public static function isValidWhatsappNumber(?string $phone): bool
    {
        return self::normalize($phone) !== null;
    }
}
