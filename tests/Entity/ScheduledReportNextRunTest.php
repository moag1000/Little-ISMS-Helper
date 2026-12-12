<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ScheduledReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Next run of a scheduled report, with a fixed clock. Monthly runs on a day the next
 * month does not have fall back to its last day — "+1 month" from the 31st lands in
 * the month after (31 Jan → 3 Mar) and must not skip February.
 */
final class ScheduledReportNextRunTest extends TestCase
{
    /** @return iterable<string, array{string, ?int, ?int, string, string}> */
    public static function cases(): iterable
    {
        yield 'daily, time still ahead today' => [ScheduledReport::SCHEDULE_DAILY, null, null, '2027-01-31 07:00', '2027-01-31 08:00'];
        yield 'daily, time passed' => [ScheduledReport::SCHEDULE_DAILY, null, null, '2027-01-31 09:00', '2027-02-01 08:00'];
        yield 'weekly, Monday from Wednesday' => [ScheduledReport::SCHEDULE_WEEKLY, 1, null, '2027-01-06 09:00', '2027-01-11 08:00'];
        yield 'monthly 31st, later this month' => [ScheduledReport::SCHEDULE_MONTHLY, null, 31, '2027-01-15 09:00', '2027-01-31 08:00'];
        yield 'monthly 31st, passed in January → end of February' => [ScheduledReport::SCHEDULE_MONTHLY, null, 31, '2027-01-31 09:00', '2027-02-28 08:00'];
        yield 'monthly 31st, passed in leap-year January' => [ScheduledReport::SCHEDULE_MONTHLY, null, 31, '2028-01-31 09:00', '2028-02-29 08:00'];
        yield 'monthly 30th, passed in March → 30 April' => [ScheduledReport::SCHEDULE_MONTHLY, null, 30, '2027-03-31 09:00', '2027-04-30 08:00'];
        yield 'monthly 1st, passed → next month' => [ScheduledReport::SCHEDULE_MONTHLY, null, 1, '2027-12-01 09:00', '2028-01-01 08:00'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function nextRun(string $schedule, ?int $dayOfWeek, ?int $dayOfMonth, string $now, string $expected): void
    {
        $report = new ScheduledReport();
        $report->setSchedule($schedule);
        $report->setDayOfWeek($dayOfWeek);
        $report->setDayOfMonth($dayOfMonth);
        $report->setPreferredTime(new \DateTimeImmutable('08:00'));

        $report->calculateNextRunAt(new \DateTimeImmutable($now));

        self::assertSame($expected, $report->getNextRunAt()?->format('Y-m-d H:i'));
    }
}
