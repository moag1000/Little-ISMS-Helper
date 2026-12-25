<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Service\Import\SampleDateShifter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SampleDateShifterTest extends TestCase
{
    #[Test]
    public function datesMoveByTheDaysBetweenReferenceAndLoadingDay(): void
    {
        $data = ['risks' => [['reviewDate' => '2025-01-22', 'at' => '2024-12-31 10:30:00', 'title' => 'Plan 2025-01-22', 'n' => 3, 'bad' => '2025-02-30']]];

        $shifted = SampleDateShifter::shift($data, new \DateTimeImmutable('2026-12-25 17:00'));

        // 2025-01-01 → 2026-12-25 = 723 days
        self::assertSame('2027-01-15', $shifted['risks'][0]['reviewDate'], 'Due three weeks after the reference day stays three weeks ahead.');
        self::assertSame('2026-12-24 10:30:00', $shifted['risks'][0]['at'], 'The time of day is kept.');
        self::assertSame('Plan 2025-01-22', $shifted['risks'][0]['title'], 'Text containing a date is not a date.');
        self::assertSame(3, $shifted['risks'][0]['n']);
        self::assertSame('2025-02-30', $shifted['risks'][0]['bad'], 'Impossible dates are left alone.');
    }

    #[Test]
    public function loadingOnTheReferenceDayChangesNothing(): void
    {
        $data = ['x' => ['2025-06-01']];

        self::assertSame($data, SampleDateShifter::shift($data, new \DateTimeImmutable(SampleDateShifter::REFERENCE_DAY)));
    }
}
