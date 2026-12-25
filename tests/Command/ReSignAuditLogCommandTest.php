<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ReSignAuditLogCommand;
use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;
use App\Service\AuditLogIntegrityService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * S46 / AL-14: re-signing does not "heal" a broken chain by itself — it refuses while the chain check
 * finds breaks, and every run leaves the entry `audit_log_resigned`.
 */
final class ReSignAuditLogCommandTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private AuditLogIntegrityService $integrity;
    private Tenant $tenant;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->integrity = new AuditLogIntegrityService($this->em, 'test-secret-for-resign');
        $this->tenant = (new Tenant())->setName('Resign')->setCode('resign-' . bin2hex(random_bytes(4)));
        $this->em->persist($this->tenant);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement("DELETE FROM audit_log WHERE tenant_id = ? OR user_name = 'system:audit-log:resign'", [$this->tenant->getId()]);
        $connection->executeStatement('DELETE FROM tenant WHERE id = ?', [$this->tenant->getId()]);
        $connection->executeStatement("DELETE FROM system_settings WHERE setting_key = ?", ['chain_lock_' . $this->tenant->getId()]);
        parent::tearDown();
    }

    #[Test]
    public function aBrokenChainIsNotHealedWithoutAcceptBreaks(): void
    {
        $this->row();
        $second = $this->row();
        $this->row();
        $this->em->getConnection()->executeStatement('UPDATE audit_log SET description = ? WHERE id = ?', ['rewritten', $second->getId()]);
        $this->em->clear();
        $after = (int) $this->em->getConnection()->fetchOne('SELECT MIN(id) - 1 FROM audit_log WHERE tenant_id = ?', [$this->tenant->getId()]);

        self::assertSame(Command::FAILURE, $this->resign($after, false));
        self::assertNotSame([], $this->integrity->verifyChain($this->tenant)->issues, 'the break is still visible');

        self::assertSame(Command::SUCCESS, $this->resign($after, true));
        self::assertSame([], $this->integrity->verifyChain($this->tenant)->issues);
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM audit_log WHERE action = 'audit_log_resigned' AND user_name = 'system:audit-log:resign'",
        ));
    }

    private function resign(int $after, bool $acceptBreaks): int
    {
        $command = new ReSignAuditLogCommand(
            static::getContainer()->get(AuditLogRepository::class),
            $this->integrity,
            $this->em,
            static::getContainer()->get(AuditLogger::class),
        );

        return $command(new SymfonyStyle(new ArrayInput([]), new BufferedOutput()), $after, false, 500, $acceptBreaks);
    }

    private function row(): AuditLog
    {
        $log = new AuditLog();
        $log->setTenant($this->em->getReference(Tenant::class, $this->tenant->getId()));
        $log->setEntityType('Asset');
        $log->setEntityId(1);
        $log->setAction('update');
        $log->setUserName('resign@example.com');
        $log->setDescription('entry ' . bin2hex(random_bytes(6)));
        $this->integrity->sign($log);
        $this->em->persist($log);
        $this->em->flush();

        return $log;
    }
}
