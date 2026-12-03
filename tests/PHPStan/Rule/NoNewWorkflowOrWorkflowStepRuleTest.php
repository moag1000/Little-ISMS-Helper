<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use App\Tests\PHPStan\Rule\Gate\GateRuleTestCase;
use PHPStan\Rules\Rule;
use PHPUnit\Framework\Attributes\Test;

/**
 * The deprecated Workflow / WorkflowStep entities are not created in production code (Y.4): `new`, a subclass,
 * an anonymous subclass and `clone` are red.
 *
 * @extends GateRuleTestCase<NoNewWorkflowOrWorkflowStepRule>
 */
final class NoNewWorkflowOrWorkflowStepRuleTest extends GateRuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoNewWorkflowOrWorkflowStepRule(self::createReflectionProvider());
    }

    #[Test]
    public function noNewWorkflowRowsInEverySpelling(): void
    {
        $this->assertFixture('src/Service/GateFixture/WorkflowEntityService.php');
    }
}
