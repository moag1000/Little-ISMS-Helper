<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\EntityId;
use PHPUnit\Framework\TestCase;

final class EntityIdTest extends TestCase
{
    public function testReadsTheIdOfAnObjectThatHasOne(): void
    {
        $entity = new class () {
            public function getId(): int
            {
                return 7;
            }
        };

        self::assertSame(7, EntityId::of($entity));
    }

    public function testObjectsWithoutAnIdOrWithoutAValueGiveNull(): void
    {
        self::assertNull(EntityId::of(new \stdClass()));
        self::assertNull(EntityId::of(new class () {
            public function getId(): ?int
            {
                return null;
            }
        }));
    }
}
