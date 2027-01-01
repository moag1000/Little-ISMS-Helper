<?php

declare(strict_types=1);

namespace App\Lifecycle\Guard;

use App\Entity\DataBreach;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * The draft of a data breach (the automatic one from an incident) may lack the content of the notification, no other
 * state may (Art. 33(3): categories, nature, consequences, measures — group "Reportable" on the entity). Every step out
 * of the draft and every later step (notification to the authority, to the persons, closing) waits until they are
 * there, whoever triggers it: the button, the auto-transition, REST or the assistant all pass the workflow.
 */
#[AsEventListener(event: 'workflow.data_breach_lifecycle.guard', method: 'onGuard')]
final class DataBreachReportableGuard
{
    public function __construct(private readonly ValidatorInterface $validator)
    {
    }

    public function onGuard(GuardEvent $event): void
    {
        $breach = $event->getSubject();
        if (!$breach instanceof DataBreach) {
            return;
        }
        $missing = [];
        foreach ($this->validator->validate($breach, null, ['Reportable']) as $violation) {
            $missing[] = $violation->getPropertyPath();
        }
        if ($missing !== []) {
            $event->setBlocked(true, 'The notification content is incomplete: ' . implode(', ', array_unique($missing)));
        }
    }
}
