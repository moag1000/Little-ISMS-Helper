<?php

declare(strict_types=1);

namespace App\Lifecycle\Guard;

use App\Entity\Document;
use App\Service\PolicyWizard\PolicyDpoStatementService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * A policy that carries privacy text is not approved before the data protection officer has been heard on exactly that
 * text. The statement is advice: the officer approves nothing. Submitting for review stays open.
 */
#[AsEventListener(event: 'workflow.document_lifecycle.guard.approve', method: 'onGuard')]
final class PolicyDpoStatementGuard
{
    public function __construct(private readonly PolicyDpoStatementService $statements)
    {
    }

    public function onGuard(GuardEvent $event): void
    {
        $document = $event->getSubject();
        if ($document instanceof Document && $this->statements->isOpen($document)) {
            $event->setBlocked(true, 'The data protection officer has not given a statement on this policy text yet');
        }
    }
}
