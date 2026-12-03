<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\RiskAppetite;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * S42 (N10-04): an approval vouches for the values it was given on. A flush that changes any
 * other field of an approved risk appetite takes the approval back — for every writer (form,
 * REST, MCP, import, restore of single rows), not only for the controller that used to do it.
 * A flush that stamps or clears the approval itself (the approve action, a restore carrying the
 * file's whole state) is left alone.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ApprovalWithdrawalGuard
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof RiskAppetite || !$entity->isApproved()) {
                continue;
            }
            $changes = array_keys($uow->getEntityChangeSet($entity));
            if (array_intersect($changes, ['approvedBy', 'approvedAt']) !== []) {
                continue;
            }
            if (array_diff($changes, RiskAppetite::APPROVAL_NEUTRAL_FIELDS) === []) {
                continue;
            }
            $entity->withdrawApproval();
            $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(RiskAppetite::class), $entity);
        }
    }
}
