<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use App\Service\Workflow\WorkflowSubjectResolver;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Registry;

/**
 * Phantom-function guard: every configured `lifecycle.approval_bridges` entry names a type an approval
 * chain really stores (WorkflowSubjectResolver), a workflow that supports that record class and
 * transitions that exist in it — discovered from the configuration, nothing listed here.
 */
final class ApprovalBridgesContractTest extends KernelTestCase
{
    #[Test]
    public function everyBridgeHitsAStoredTypeAndAnExistingTransition(): void
    {
        self::bootKernel();
        $bridges = self::getContainer()->getParameter('lifecycle.approval_bridges');
        $registry = self::getContainer()->get('workflow.registry');
        self::assertInstanceOf(Registry::class, $registry);
        self::assertNotEmpty($bridges, 'a bridge-less configuration makes this guard hollow');

        foreach ($bridges as $type => $bridge) {
            $class = WorkflowSubjectResolver::recordClass((string) $type);
            self::assertNotNull($class, sprintf('bridge "%s" is no stored chain type', $type));

            $workflow = $registry->get(new $class(), $bridge['workflow']);
            $names = array_map(static fn ($t): string => $t->getName(), $workflow->getDefinition()->getTransitions());
            self::assertNotEmpty($bridge['transitions'], sprintf('bridge "%s" applies no transition', $type));
            foreach ($bridge['transitions'] as $transition) {
                self::assertContains($transition, $names, sprintf('bridge "%s": %s has no transition "%s"', $type, $bridge['workflow'], $transition));
            }
        }
    }
}
