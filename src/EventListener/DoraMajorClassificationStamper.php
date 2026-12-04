<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Incident;
use App\Service\Incident\ReportingPlanner;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * S44: the moment an incident is classified as a major ICT-related incident
 * starts the DORA initial-notification clock (Delegated Regulation (EU)
 * 2025/301 Art. 5: four hours after the classification, at the latest 24 hours
 * after awareness). Whatever writes the classification — incident form, REST,
 * MCP, bulk import, restore — the save that turns it to major stamps the time;
 * a save that takes "major" away clears it, so a later re-classification
 * starts a new clock. Saves that do not touch the classification leave the
 * stamp alone (incidents classified before this listener existed keep "not
 * recorded" until someone enters the time with a reason).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class DoraMajorClassificationStamper
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $now = new DateTimeImmutable();

        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates()] as $entity) {
            if (!$entity instanceof Incident
                || !array_key_exists('ictIncidentClassification', $uow->getEntityChangeSet($entity))
            ) {
                continue;
            }
            if (self::stamp($entity, $now)) {
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Incident::class), $entity);
            }
        }
    }

    /** Bring the stamp in line with the classification; true when it changed. */
    public static function stamp(Incident $incident, DateTimeImmutable $now): bool
    {
        $major = $incident->getIctIncidentClassification() === ReportingPlanner::DORA_MAJOR;
        $stamped = $incident->getDoraMajorClassifiedAt() !== null;
        if ($major === $stamped) {
            return false;
        }
        $incident->setDoraMajorClassifiedAt($major ? $now : null);

        return true;
    }
}
