<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PHPStan\Rules\Rule;
use PHPUnit\Framework\Attributes\Test;

/**
 * Gate 107 (G1a): dynamic calls, dynamic `new`, reflection writes, Closure::bind, unserialize and class names as
 * strings — the spellings that hide a call from every other gate.
 *
 * @extends GateRuleTestCase<DynamicCallRule>
 */
final class DynamicCallRuleTest extends GateRuleTestCase
{
    protected function getRule(): Rule
    {
        return new DynamicCallRule($this->createReflectionProvider());
    }

    #[Test]
    public function hidingSpellingsAreReported(): void
    {
        $this->assertFixture('src/Service/GateFixture/DynamicCalls.php');
    }
}
