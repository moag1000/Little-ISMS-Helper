<?php

declare(strict_types=1);

namespace App\Util;

/**
 * The one way to number records ("INC-2026-0121"): the highest number already issued under the
 * prefix, counted as a NUMBER, plus one. Reading the last characters of the "largest" string
 * instead produced "INC-2026--119" for an existing "INC-2026-120", and a duplicate at 1000 (#1658).
 */
final class SequenceNumber
{
    /**
     * @param iterable<mixed> $existing numbers already issued with this prefix (any width)
     */
    public static function next(string $prefix, iterable $existing, int $width): string
    {
        $highest = 0;
        foreach ($existing as $number) {
            if (preg_match('/(\d+)$/', (string) $number, $match) === 1) {
                $highest = max($highest, (int) $match[1]);
            }
        }

        return $prefix . str_pad((string) ($highest + 1), $width, '0', STR_PAD_LEFT);
    }
}
