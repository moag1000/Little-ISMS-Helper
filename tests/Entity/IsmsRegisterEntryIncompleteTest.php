<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\IsmsRegisterEntry;
use App\Enum\RegisterType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1702: a TISAX label without objective, scope ID and closing meeting was shown as "current". */
final class IsmsRegisterEntryIncompleteTest extends TestCase
{
    #[Test]
    public function aTisaxLabelWithoutItsEssentialsIsIncomplete(): void
    {
        $entry = (new IsmsRegisterEntry())->setType(RegisterType::TISAX_LABEL);

        self::assertTrue($entry->isIncomplete());
        self::assertSame(['category', 'reference', 'effectiveFrom'], $entry->missingFields());

        $entry->setCategory('confidential')->setReference('SCOPE-1')->setEffectiveFrom(new \DateTimeImmutable('2026-01-01'));
        self::assertFalse($entry->isIncomplete());
    }

    #[Test]
    public function otherRegistersAreNotAffected(): void
    {
        self::assertFalse((new IsmsRegisterEntry())->setType(RegisterType::ROLE)->isIncomplete());
    }
}
