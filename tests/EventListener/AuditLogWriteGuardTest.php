<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\Entity\AuditLog;
use App\EventListener\AuditLogWriteGuard;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-34: the audit log is append-only — a stored entry is neither changed nor removed by a flush,
 * except inside the explicit rewrite of the re-sign command and the restore.
 */
final class AuditLogWriteGuardTest extends KernelTestCase
{
    #[Test]
    public function aStoredEntryCannotBeChangedOrRemovedByAFlush(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $log = (new AuditLog())->setEntityType('GuardProbe')->setAction('update')->setUserName('guard');
        $em->persist($log);
        $em->flush();
        $id = $log->getId();

        try {
            $log->setDescription('rewritten');
            try {
                $em->flush();
                self::fail('A changed audit entry must not flush.');
            } catch (\App\Exception\Security\AuditLogAppendOnlyException $e) {
                self::assertStringContainsString('append-only', $e->getMessage());
            }
            $em->clear();

            $again = $em->find(AuditLog::class, $id);
            $em->remove($again);
            try {
                $em->flush();
                self::fail('A removed audit entry must not flush.');
            } catch (\App\Exception\Security\AuditLogAppendOnlyException) {
                $em->clear();
            }

            $rewritten = $em->find(AuditLog::class, $id);
            AuditLogWriteGuard::rewriting(static function () use ($em, $rewritten): void {
                $rewritten->setDescription('allowed rewrite');
                $em->flush();
            });
            self::assertSame('allowed rewrite', $em->find(AuditLog::class, $id)->getDescription());
        } finally {
            $em->getConnection()->executeStatement('DELETE FROM audit_log WHERE entity_type = ?', ['GuardProbe']);
        }
    }
}
