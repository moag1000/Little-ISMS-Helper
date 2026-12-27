<?php

declare(strict_types=1);

namespace App\Util;

/**
 * A non-negative number as a person types it in the German (default) or English interface: "20,5", "1.234,5", "500.000", "20.5".
 *
 * Rules (an input that fits none is refused, never guessed): a comma is the decimal separator; a dot is a
 * thousands separator only when every group after it has exactly three digits ("500.000", "1.234,5"), otherwise it
 * is a decimal point ("20.5"). Spaces are ignored. Signs, letters and a second decimal separator are refused.
 * {@see format()} writes a value in the one form that {@see parse()} reads back unchanged, so a page that shows
 * the value again and is sent again keeps it.
 *
 * English reads the other way round: a dot is the decimal point, a comma a thousands separator when every group
 * after it has exactly three digits ("900,000", "1,234.5"); any other comma is refused, never read as a decimal
 * ("900,000" is nine hundred thousand, not 900).
 */
final class LocalizedNumber
{
    public static function parse(string $raw, string $locale = 'de'): ?float
    {
        $s = str_replace([' ', "\u{a0}", "\u{202f}"], '', trim($raw));
        if ($s === '' || preg_match('/^[0-9.,]+$/', $s) !== 1) {
            return null;
        }
        if (str_starts_with($locale, 'en')) {
            return self::parseEnglish($s);
        }
        if (str_contains($s, ',')) {
            // Dots before the comma must be thousands separators.
            if (substr_count($s, ',') !== 1) {
                return null;
            }
            [$int, $frac] = explode(',', $s);
            if ($frac === '' || !self::validInteger($int)) {
                return null;
            }
            $s = str_replace('.', '', $int) . '.' . $frac;
        } elseif (str_contains($s, '.')) {
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s) === 1) {
                $s = str_replace('.', '', $s);
            } elseif (substr_count($s, '.') !== 1 || $s[0] === '.' || str_ends_with($s, '.')) {
                return null;
            }
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public static function format(float $value, string $locale = 'de'): string
    {
        $plain = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return str_starts_with($locale, 'en') ? $plain : str_replace('.', ',', $plain);
    }

    private static function parseEnglish(string $s): ?float
    {
        if (str_contains($s, ',')) {
            if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s) !== 1) {
                return null;
            }
            $s = str_replace(',', '', $s);
        } elseif (substr_count($s, '.') > 1 || $s[0] === '.' || str_ends_with($s, '.')) {
            return null;
        }

        return is_numeric($s) ? (float) $s : null;
    }

    private static function validInteger(string $int): bool
    {
        return preg_match('/^\d+$/', $int) === 1 || preg_match('/^\d{1,3}(\.\d{3})+$/', $int) === 1;
    }
}
