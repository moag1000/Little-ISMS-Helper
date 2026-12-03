<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use App\Tests\PHPStan\Rule\Gate\GateRuleTestCase;
use PHPStan\Rules\Rule;
use PHPUnit\Framework\Attributes\Test;

/**
 * A pure enum must not reach a JSON payload (G115-G121).
 *
 * @extends GateRuleTestCase<NoEnumInJsonResponseRule>
 */
final class NoEnumInJsonResponseRuleTest extends GateRuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoEnumInJsonResponseRule();
    }

    #[Test]
    public function pureEnumsInPayloadsAreReported(): void
    {
        $this->assertFixture('src/Controller/GateFixture/JsonEnumController.php');
    }
}
