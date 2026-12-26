<?php

declare(strict_types=1);

namespace App\Service\Authority;

/**
 * Format and check digits of a legal entity identifier (ISO 17442-1). Says nothing about whether the LEI is
 * issued; the authority checks that against the GLEIF data.
 */
final class Iso17442
{
    public static function isValid(string $lei): bool
    {
        if (preg_match('/^[A-Z0-9]{18}[0-9]{2}$/', $lei) !== 1) {
            return false;
        }
        $digits = '';
        foreach (str_split($lei) as $char) {
            $digits .= (string) base_convert($char, 36, 10);
        }
        $remainder = 0;
        foreach (str_split($digits) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }
}
