<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\Param;
use PHPUnit\Framework\TestCase;

final class ParamTest extends TestCase
{
    public function testAStringParameterPassesThrough(): void
    {
        self::assertSame('/var/www', Param::string('/var/www'));
    }

    public function testAnythingElseFailsLoudlyInsteadOfBecomingAPath(): void
    {
        $this->expectException(\LogicException::class);
        Param::string(['/var/www']);
    }

    public function testAKnownClassNamePassesThrough(): void
    {
        self::assertSame(\stdClass::class, Param::classString(\stdClass::class));
    }

    public function testAnUnknownClassNameFailsLoudlyInsteadOfReachingDoctrine(): void
    {
        $this->expectException(\App\Exception\InvalidArgument\InvalidArgumentException::class);
        Param::classString('App\\Entity\\DoesNotExist');
    }

    public function testANonEmptyValuePassesThrough(): void
    {
        self::assertSame('a@example.org', Param::nonEmpty('a@example.org', 'email'));
    }

    public function testNullAndEmptyAreRefusedBeforeTheLibraryTriesThem(): void
    {
        $this->expectException(\App\Exception\InvalidArgument\InvalidArgumentException::class);
        Param::nonEmpty('', 'email');
    }
}
