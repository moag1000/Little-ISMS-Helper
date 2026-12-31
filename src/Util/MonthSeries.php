<?php

declare(strict_types=1);

namespace App\Util;

use DateTimeImmutable;
use DateTimeInterface;
use IntlDateFormatter;

/**
 * The months of a chart or a forecast (#1767). `modify("-N months")` on the 29th to 31st runs past the end of the
 * target month ("31 Dec minus one month" is "31 Nov", that is 1 Dec), so a series built from it skips a month and
 * shows another twice. Counting from the first day of the month cannot overshoot.
 */
final class MonthSeries
{
    /**
     * The first day (00:00) of each of the last $count months, oldest first, the month of $now last.
     *
     * @return list<DateTimeImmutable>
     */
    public static function startsBack(DateTimeInterface $now, int $count): array
    {
        $current = self::firstOfMonth($now);
        $starts = [];
        for ($i = $count - 1; $i >= 0; --$i) {
            $starts[] = $current->modify(sprintf('-%d months', $i));
        }

        return $starts;
    }

    /**
     * The first day (00:00) of each of the next $count months after the month of $now.
     *
     * @return list<DateTimeImmutable>
     */
    public static function startsAhead(DateTimeInterface $now, int $count): array
    {
        $current = self::firstOfMonth($now);
        $starts = [];
        for ($i = 1; $i <= $count; ++$i) {
            $starts[] = $current->modify(sprintf('+%d months', $i));
        }

        return $starts;
    }

    /** "Dez. 2026" in German, "Dec 2026" in English: the language of the page (PHP's default locale follows the request). */
    public static function label(DateTimeInterface $month, ?string $locale = null): string
    {
        $formatter = new IntlDateFormatter($locale ?? \Locale::getDefault(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $month->getTimezone(), null, 'MMM y');
        $label = $formatter->format($month);

        return is_string($label) ? $label : $month->format('M Y');
    }

    private static function firstOfMonth(DateTimeInterface $date): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($date)->modify('first day of this month')->setTime(0, 0);
    }
}
