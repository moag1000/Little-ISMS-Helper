<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\SequenceNumber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SequenceNumberTest extends TestCase
{
    #[Test]
    public function startsAtOneWithoutExistingNumbers(): void
    {
        self::assertSame('INC-2026-0001', SequenceNumber::next('INC-2026-', [], 4));
    }

    #[Test]
    public function threeDigitNumbersFromSeedDataDoNotBreakTheCount(): void
    {
        // The old code read the last four characters: "-120" counted on as "INC-2026--119".
        self::assertSame('INC-2026-0121', SequenceNumber::next('INC-2026-', ['INC-2026-120'], 4));
        self::assertSame('INC-2026-0122', SequenceNumber::next('INC-2026-', ['INC-2026-120', 'INC-2026-0121'], 4));
    }

    #[Test]
    public function numbersAreComparedAsNumbersNotAsStrings(): void
    {
        self::assertSame('BREACH-2026-1000', SequenceNumber::next('BREACH-2026-', ['BREACH-2026-999', 'BREACH-2026-998'], 3));
        self::assertSame('BREACH-2026-1001', SequenceNumber::next('BREACH-2026-', ['BREACH-2026-1000', 'BREACH-2026-999'], 3));
    }
}
