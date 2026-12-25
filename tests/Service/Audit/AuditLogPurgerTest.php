<?php

declare(strict_types=1);

namespace App\Tests\Service\Audit;

use App\Service\Audit\AuditLogPurger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-33: deleting audit rows after retention always leaves the meta entry `audit_log_purge`;
 * the weekly handler and the cleanup command go through the same purger.
 */
final class AuditLogPurgerTest extends KernelTestCase
{
    #[Test]
    public function purgingOldRowsLeavesAnAuditLogPurgeEntry(): void
    {
        self::bootKernel();
        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $marker = 'purge-probe-' . bin2hex(random_bytes(4));
        $connection->executeStatement(
            "INSERT INTO audit_log (entity_type, action, user_name, created_at, chain_id, hmac_version) VALUES (?, 'update', 'probe', '2000-01-01 00:00:00', 0, 1)",
            [$marker],
        );

        $deleted = static::getContainer()->get(AuditLogPurger::class)
            ->purge(new \DateTimeImmutable('2000-01-02 00:00:00'), 365, 'system:test-purge');

        self::assertGreaterThanOrEqual(1, $deleted);
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM audit_log WHERE entity_type = ?', [$marker]));
        $meta = $connection->fetchOne(
            "SELECT id FROM audit_log WHERE action = 'audit_log_purge' AND user_name = 'system:test-purge'",
        );
        self::assertNotFalse($meta, 'the purge is evidenced in the log itself');
        $connection->executeStatement("DELETE FROM audit_log WHERE action = 'audit_log_purge' AND user_name = 'system:test-purge'");
    }
}
