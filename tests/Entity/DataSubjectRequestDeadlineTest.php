<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\DataSubjectRequest;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Art. 12(3) GDPR counts calendar months, not 30 days. */
final class DataSubjectRequestDeadlineTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function receipts(): iterable
    {
        yield 'january 31 ends on last day of february' => ['2026-01-31', '2026-02-28'];
        yield 'march 15' => ['2026-03-15', '2026-04-15'];
        yield 'july 31 has 31 days' => ['2026-07-31', '2026-08-31'];
    }

    #[Test]
    #[DataProvider('receipts')]
    public function deadlineIsOneCalendarMonth(string $received, string $expected): void
    {
        $request = new DataSubjectRequest();
        $request->setReceivedAt(new DateTimeImmutable($received));
        $request->onPrePersist();

        self::assertSame($expected, $request->getDeadlineAt()?->format('Y-m-d'));
    }
}
