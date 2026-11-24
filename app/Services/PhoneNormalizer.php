<?php

namespace App\Services;

class PhoneNormalizer
{
    public static function normalize(?string $phone, string $defaultCountryCode = '971'): string
    {
        if (! $phone) {
            return '';
        }

        $trimmed = trim($phone);
        $hasPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }

        if (! $hasPlus && str_starts_with($digits, '0') && strlen($digits) <= 10) {
            $digits = $defaultCountryCode . ltrim($digits, '0');
        }

        return '+' . $digits;
    }

    public static function digitsOnly(?string $phone): string
    {
        return preg_replace('/\D+/', '', self::normalize($phone)) ?? '';
    }
}
