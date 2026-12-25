<?php

declare(strict_types=1);

namespace App\Lifecycle\Guard;

use App\Entity\Document;
use App\Service\PolicyWizard\PolicyVariableSubstitutor;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * A generated policy with a value still marked "[zu ergänzen: …]" is not approved: the
 * approval would put a hole in the text on record as the organisation's rule. The marker
 * is what the generator leaves for a value nobody entered; filling the value (profile,
 * record or the text itself) and generating again, or editing the text, lifts the block.
 * Review ("submit_for_review") stays open, that is where the gaps get filled.
 */
#[AsEventListener(event: 'workflow.document_lifecycle.guard.approve', method: 'onGuard')]
final class PolicyOpenValuesGuard
{
    public function onGuard(GuardEvent $event): void
    {
        $document = $event->getSubject();
        if (!$document instanceof Document || $document->getGeneratedFromTemplate() === null) {
            return;
        }
        $open = PolicyVariableSubstitutor::openNames((string) $document->getPolicyBody());
        if ($open !== []) {
            $event->setBlocked(true, 'Policy text still lacks values: ' . implode(', ', $open));
        }
    }
}
