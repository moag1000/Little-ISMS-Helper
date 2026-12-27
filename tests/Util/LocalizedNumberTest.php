<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\LocalizedNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LocalizedNumberTest extends TestCase
{
    /** @return iterable<string, array{string, ?float}> */
    public static function inputs(): iterable
    {
        yield 'decimal comma' => ['20,5', 20.5];
        yield 'decimal point' => ['20.5', 20.5];
        yield 'thousands and decimal' => ['1.234,5', 1234.5];
        yield 'thousands only' => ['500.000', 500000.0];
        yield 'plain' => ['31 000', 31000.0];
        yield 'zero' => ['0', 0.0];
        yield 'letters' => ['abc', null];
        yield 'negative' => ['-5', null];
        yield 'two commas' => ['3,000,000', null];
        yield 'dot after comma' => ['1,5.5', null];
        yield 'bad group' => ['1.23,4', null];
        yield 'trailing dot' => ['5.', null];
        yield 'empty' => ['', null];
    }

    #[Test]
    #[DataProvider('inputs')]
    public function readsWhatAPersonTypes(string $raw, ?float $expected): void
    {
        self::assertSame($expected, LocalizedNumber::parse($raw));
    }

    #[Test]
    #[DataProvider('inputs')]
    public function aShownValueIsReadBackUnchanged(string $raw, ?float $expected): void
    {
        if ($expected === null) {
            self::markTestSkipped('refused input');
        }
        self::assertSame($expected, LocalizedNumber::parse(LocalizedNumber::format($expected)));
    }

    /** #1706: "900,000" is nine hundred thousand in English, never 900. */
    #[Test]
    #[DataProvider('englishInputs')]
    public function readsEnglishTheOtherWayRound(string $raw, ?float $expected): void
    {
        self::assertSame($expected, LocalizedNumber::parse($raw, 'en'));
        if ($expected !== null) {
            self::assertSame($expected, LocalizedNumber::parse(LocalizedNumber::format($expected, 'en'), 'en'));
        }
    }

    /** @return iterable<string, array{string, ?float}> */
    public static function englishInputs(): iterable
    {
        yield 'thousands comma' => ['900,000', 900000.0];
        yield 'thousands and decimal' => ['1,234.5', 1234.5];
        yield 'decimal point' => ['20.5', 20.5];
        yield 'plain' => ['500000', 500000.0];
        yield 'german style is refused' => ['20,5', null];
        yield 'comma not in groups of three' => ['1,23,456', null];
        yield 'two decimal points' => ['1.2.3', null];
    }
}
