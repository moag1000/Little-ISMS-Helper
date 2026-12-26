<?php

declare(strict_types=1);

namespace App\Tests\Service\Authority;

use App\Service\Authority\DoraRoiReferenceDate;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoraRoiReferenceDateTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function days(): iterable
    {
        yield 'submission window March 2026' => ['2026-03-09 10:00:00', '2025-12-31'];
        yield 'first day of the year' => ['2027-01-01 00:00:00', '2026-12-31'];
        yield 'stand day itself is not yet complete' => ['2026-12-31 23:59:59', '2025-12-31'];
    }

    #[Test]
    #[DataProvider('days')]
    public function itIsYearEndOfThePreviousYear(string $now, string $expected): void
    {
        $date = DoraRoiReferenceDate::forExportDay(new DateTimeImmutable($now));

        self::assertSame($expected, $date->format('Y-m-d'));
    }
}
