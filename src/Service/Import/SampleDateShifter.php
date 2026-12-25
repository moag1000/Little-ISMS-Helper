<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * The sample data (fixtures/sample_*.yaml) was written with fixed dates around early 2025. Loaded later, hundreds
 * of its duties would be overdue at once. Every plain date or date-time value is moved by the days between the
 * fixture's reference day and the day of loading, so "due in three weeks" stays that way.
 */
final class SampleDateShifter
{
    /** The day the fixtures' dates are written for. */
    public const string REFERENCE_DAY = '2025-01-01';

    private const string PATTERN = '/^(\d{4}-\d{2}-\d{2})((?:[ T]\d{2}:\d{2}(?::\d{2})?)?)$/';

    /**
     * @param array<array-key, mixed> $data parsed YAML
     *
     * @return array<array-key, mixed>
     */
    public static function shift(array $data, \DateTimeImmutable $today): array
    {
        $days = (int) (new \DateTimeImmutable(self::REFERENCE_DAY))->diff($today->setTime(0, 0))->format('%r%a');

        return $days === 0 ? $data : self::walk($data, $days);
    }

    /**
     * @param array<array-key, mixed> $node
     *
     * @return array<array-key, mixed>
     */
    private static function walk(array $node, int $days): array
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = self::walk($value, $days);
            } elseif (is_string($value) && preg_match(self::PATTERN, $value, $m) === 1) {
                $moved = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[1]);
                if ($moved !== false && $moved->format('Y-m-d') === $m[1]) {
                    $node[$key] = $moved->modify(sprintf('%+d days', $days))->format('Y-m-d') . $m[2];
                }
            }
        }

        return $node;
    }
}
