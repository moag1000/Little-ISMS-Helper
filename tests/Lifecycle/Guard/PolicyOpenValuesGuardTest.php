<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle\Guard;

use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Lifecycle\Guard\PolicyOpenValuesGuard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;

final class PolicyOpenValuesGuardTest extends TestCase
{
    #[Test]
    public function blocksApprovalWhileAValueIsOpen(): void
    {
        foreach (['[zu ergänzen: risk.appetite_tier]', '[to be completed: risk.appetite_tier]'] as $marker) {
            $event = $this->event('Stufe ' . $marker . ' gilt.', generated: true);
            (new PolicyOpenValuesGuard())->onGuard($event);
            self::assertTrue($event->isBlocked(), $marker);
            self::assertStringContainsString('risk.appetite_tier', $event->getTransitionBlockerList()->getIterator()->current()->getMessage());
        }
    }

    #[Test]
    public function passesWhenFilledOrNotGenerated(): void
    {
        $filled = $this->event('Stufe 3 gilt.', generated: true);
        (new PolicyOpenValuesGuard())->onGuard($filled);
        self::assertFalse($filled->isBlocked());

        $uploaded = $this->event('[zu ergänzen: x]', generated: false);
        (new PolicyOpenValuesGuard())->onGuard($uploaded);
        self::assertFalse($uploaded->isBlocked(), 'an uploaded document is not the generator\'s text');
    }

    private function event(string $body, bool $generated): GuardEvent
    {
        $doc = new Document();
        $doc->setPolicyBody($body);
        if ($generated) {
            $doc->setGeneratedFromTemplate(new PolicyTemplate());
        }

        return new GuardEvent(
            $doc,
            new Marking(['in_review' => 1]),
            new Transition('approve', ['in_review'], ['approved']),
            $this->createStub(WorkflowInterface::class),
        );
    }
}
