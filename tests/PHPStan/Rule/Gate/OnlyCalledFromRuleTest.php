<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PHPStan\Rules\Rule;
use PHPUnit\Framework\Attributes\Test;

/**
 * #[OnlyCalledFrom] (G1a): a guarded method is called only by its owner, in every spelling, also as bulk SQL.
 *
 * @extends GateRuleTestCase<OnlyCalledFromRule>
 */
final class OnlyCalledFromRuleTest extends GateRuleTestCase
{
    protected function getRule(): Rule
    {
        return new OnlyCalledFromRule($this->createReflectionProvider());
    }

    #[Test]
    public function guardedMethodsHaveTheirOwnersOnly(): void
    {
        $this->assertFixture('src/Service/GateFixture/OnlyCalledFromWriters.php');
    }
}
