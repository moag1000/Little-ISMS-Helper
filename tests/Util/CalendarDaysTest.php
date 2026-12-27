<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Entity\DataSubjectRequest;
use App\Util\CalendarDays;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1712: due tomorrow 09:00, now today 15:00 → 1 day (the entities counted 0). */
final class CalendarDaysTest extends TestCase
{
    #[Test]
    public function aDeadlineTomorrowMorningIsOneDayAwayInTheAfternoon(): void
    {
        $now = new \DateTimeImmutable('2026-12-27 15:00:00');

        self::assertSame(1, CalendarDays::until(new \DateTimeImmutable('2026-12-28 09:00:00'), $now));
        self::assertSame(0, CalendarDays::until(new \DateTimeImmutable('2026-12-27 08:00:00'), $now));
        self::assertSame(-1, CalendarDays::until(new \DateTimeImmutable('2026-12-26 23:00:00'), $now));
        self::assertSame(7, CalendarDays::until(new \DateTimeImmutable('2027-01-03 00:00:00'), $now));
    }

    #[Test]
    public function theRequestEntityUsesTheSameCount(): void
    {
        $request = (new DataSubjectRequest())->setDeadlineAt(new \DateTimeImmutable('tomorrow 09:00'));
        $request->setExtendedDeadlineAt(null);

        self::assertSame(1, $request->getDaysUntilDeadline());
    }
}
