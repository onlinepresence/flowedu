<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phone normalisation shared by validation, SMS and student import.
 * Stores Ghana numbers in local 10-digit form (0XXXXXXXXX).
 */
final class PhoneNumber
{
    public static function ghana(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '233') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 3);
        } elseif (strlen($digits) === 9 && str_starts_with($digits, '2')) {
            $digits = '0'.$digits;
        }

        if (strlen($digits) !== 10 || ! str_starts_with($digits, '0')) {
            return null;
        }

        if (! in_array(substr($digits, 0, 3), config('college.ghana_phone_prefixes', []), true)) {
            return null;
        }

        return $digits;
    }
}
