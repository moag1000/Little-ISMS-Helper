<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\InputDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** `?date_from=x` and `?x[]=1` must become null, never a 500 (CLAUDE.md security checklist). */
final class InputDateTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function unusable(): iterable
    {
        yield 'null' => [null];
        yield 'array' => [['2026-01-01']];
        yield 'int' => [20260101];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'garbage' => ['not a date at all'];
    }

    #[Test]
    #[DataProvider('unusable')]
    public function parseReturnsNullForUnusableInput(mixed $value): void
    {
        self::assertNull(InputDate::parse($value));
    }

    #[Test]
    public function parseUnderstandsDatesAndRelativeWords(): void
    {
        self::assertSame('2026-11-07', InputDate::parse('2026-11-07')?->format('Y-m-d'));
        self::assertSame((new \DateTime('today'))->format('Y-m-d'), InputDate::parse('today')?->format('Y-m-d'));
    }

    #[Test]
    #[DataProvider('unusable')]
    public function ymdReturnsNullForUnusableInput(mixed $value): void
    {
        self::assertNull(InputDate::ymd($value));
    }

    #[Test]
    public function ymdAcceptsOnlyTheHtmlDateFormat(): void
    {
        $date = InputDate::ymd('2026-11-07');
        self::assertSame('2026-11-07 00:00:00', $date?->format('Y-m-d H:i:s'));
        self::assertNull(InputDate::ymd('07.11.2026'));
        self::assertNull(InputDate::ymd('today'));
    }
}
