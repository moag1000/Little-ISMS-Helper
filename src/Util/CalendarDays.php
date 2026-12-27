<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Calendar days between two moments, counted on the dates: due tomorrow 09:00 and now today 15:00 is 1 day, not 0
 * (#1712, same rule as "Mein Tag" since #1529). 0 is today, negative is overdue. Not seconds divided by 86400.
 */
final class CalendarDays
{
    public static function between(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        $utc = new \DateTimeZone('UTC');
        $fromDay = new \DateTimeImmutable($from->format('Y-m-d'), $utc);
        $toDay = new \DateTimeImmutable($to->format('Y-m-d'), $utc);

        return (int) $fromDay->diff($toDay)->format('%r%a');
    }

    /** Days from today (or $now) to the day of the deadline. */
    public static function until(\DateTimeInterface $deadline, ?\DateTimeInterface $now = null): int
    {
        return self::between($now ?? new \DateTimeImmutable(), $deadline);
    }
}
