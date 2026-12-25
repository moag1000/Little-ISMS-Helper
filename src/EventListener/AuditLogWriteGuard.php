<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\AuditLog;
use App\Exception\Security\AuditLogAppendOnlyException;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * The audit log is append-only (S46, AL-34): no flush changes or removes a stored row. Retention deletes by DQL
 * (`AuditLogPurger`), a fresh insert is always allowed. The two operator tools that must rewrite rows say so
 * explicitly with {@see self::rewriting()}: the re-sign command and the restore of a backup.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class AuditLogWriteGuard
{
    private static int $rewriting = 0;

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function rewriting(callable $work): mixed
    {
        ++self::$rewriting;
        try {
            return $work();
        } finally {
            --self::$rewriting;
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (self::$rewriting > 0) {
            return;
        }
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        foreach ([...$unitOfWork->getScheduledEntityUpdates(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof AuditLog) {
                throw new AuditLogAppendOnlyException('The audit log is append-only: a stored entry is neither changed nor removed.');
            }
        }
    }
}
