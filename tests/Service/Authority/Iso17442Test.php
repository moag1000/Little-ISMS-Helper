<?php

declare(strict_types=1);

namespace App\Tests\Service\Authority;

use App\Service\Authority\Iso17442;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Iso17442Test extends TestCase
{
    #[Test]
    #[DataProvider('leis')]
    public function checksFormatAndCheckDigits(string $lei, bool $valid): void
    {
        self::assertSame($valid, Iso17442::isValid($lei));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function leis(): iterable
    {
        yield 'valid' => ['5493001KJTIIGC8Y1R12', true];
        yield 'one digit changed' => ['5493001KJTIIGC8Y1R13', false];
        yield 'too short' => ['5493001KJTIIGC8Y1R1', false];
        yield 'lower case is not normalised here' => ['5493001kjtiigc8y1r12', false];
        yield 'empty' => ['', false];
    }
}
