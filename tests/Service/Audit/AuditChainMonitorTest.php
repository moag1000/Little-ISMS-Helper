<?php

declare(strict_types=1);

namespace App\Tests\Service\Audit;

use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Repository\SystemSettingsRepository;
use App\Schedule;
use App\Service\Audit\AuditChainMonitor;
use App\Service\AuditLogIntegrityService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-12: the chain check runs by itself (schedule), keeps its result and raises an alert for the
 * administrators of the affected organisation; a missing key is an alert in production, not silence.
 */
final class AuditChainMonitorTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SystemSettingsRepository $settings;
    private Tenant $a;
    private Tenant $b;
    private mixed $previousStatus = false;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->settings = static::getContainer()->get(SystemSettingsRepository::class);
        $this->a = $this->tenant('a');
        $this->b = $this->tenant('b');
        $this->em->flush();
        // Ids of removed organisations are reused in this suite and their audit rows keep their chain_id: start empty.
        $this->em->getConnection()->executeStatement(
            'DELETE FROM audit_log WHERE chain_id IN (?, ?)',
            [(int) $this->a->getId(), (int) $this->b->getId()],
        );
        $this->previousStatus = $this->em->getConnection()->fetchOne(
            "SELECT value FROM system_settings WHERE category = 'audit_log' AND setting_key = 'chain_status'",
        );
    }

    /** No transactional rollback in this suite: remove what the test wrote. */
    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        $ids = [(int) $this->a->getId(), (int) $this->b->getId()];
        $connection->executeStatement('DELETE FROM audit_log WHERE tenant_id IN (?, ?) OR chain_id IN (?, ?)', [...$ids, ...$ids]);
        $connection->executeStatement('DELETE FROM tenant WHERE id IN (?, ?)', $ids);
        $connection->executeStatement(
            "DELETE FROM system_settings WHERE category = 'audit_log' AND setting_key IN (?, ?)",
            ['chain_lock_' . $ids[0], 'chain_lock_' . $ids[1]],
        );
        $where = "category = 'audit_log' AND setting_key = 'chain_status'";
        if ($this->previousStatus === false) {
            $connection->executeStatement('DELETE FROM system_settings WHERE ' . $where);
        } else {
            $connection->executeStatement('UPDATE system_settings SET value = ? WHERE ' . $where, [$this->previousStatus]);
        }
        parent::tearDown();
    }

    #[Test]
    public function theScheduleRunsTheChainCheck(): void
    {
        $commands = array_column(Schedule::COMMAND_TASKS, 1);

        self::assertNotEmpty(array_filter(
            $commands,
            static fn (string $c): bool => str_starts_with($c, 'app:audit-log:verify'),
        ));
    }

    #[Test]
    public function aBreakInOneChainAlertsOnlyThatOrganisationAndAnIntactRunClearsIt(): void
    {
        $integrity = new AuditLogIntegrityService($this->em, 'test-secret-for-the-monitor', $this->settings);
        $monitor = new AuditChainMonitor($integrity, $this->settings, 'test');
        $this->row($integrity, $this->a);
        $b1 = $this->row($integrity, $this->b);
        $this->row($integrity, $this->b);
        $this->em->getConnection()->executeStatement(
            'UPDATE audit_log SET description = ? WHERE id = ?',
            ['rewritten', $b1->getId()],
        );
        $this->em->clear();

        $status = $monitor->run();

        self::assertArrayHasKey((string) $this->b->getId(), $status['chains']);
        self::assertArrayNotHasKey((string) $this->a->getId(), $status['chains']);
        $alert = $monitor->alertFor((int) $this->b->getId(), false, false);
        self::assertSame('chain_broken', $alert['reason'] ?? null);
        self::assertStringContainsString('#' . $b1->getId() . ' (hmac_invalid)', (string) $alert['sample']);
        self::assertNull($monitor->alertFor((int) $this->a->getId(), false, false));

        $this->em->getConnection()->executeStatement('DELETE FROM audit_log WHERE tenant_id = ?', [$this->b->getId()]);
        $monitor->run();
        self::assertNull($monitor->alertFor((int) $this->b->getId(), false, false));
    }

    #[Test]
    public function aMissingKeyIsAnAlertInProductionForTheOperatorOnly(): void
    {
        $off = new AuditLogIntegrityService($this->em, '');
        // No chain status of the shared settings table: another test of the run may have left one for id 1.
        $noStatus = $this->createStub(SystemSettingsRepository::class);

        $production = new AuditChainMonitor($off, $noStatus, 'prod');
        self::assertSame('key_missing', $production->alertFor(1, false, true)['reason'] ?? null);
        self::assertNull($production->alertFor(1, false, false));
        self::assertNull((new AuditChainMonitor($off, $noStatus, 'dev'))->alertFor(1, false, true));
    }

    private function tenant(string $suffix): Tenant
    {
        $tenant = new Tenant();
        $tenant->setName('Monitor ' . $suffix);
        $tenant->setCode('monitor-' . $suffix . '-' . bin2hex(random_bytes(4)));
        $this->em->persist($tenant);

        return $tenant;
    }

    private function row(AuditLogIntegrityService $integrity, Tenant $tenant): AuditLog
    {
        $log = new AuditLog();
        $log->setTenant($this->em->getReference(Tenant::class, $tenant->getId()));
        $log->setEntityType('Asset');
        $log->setEntityId(1);
        $log->setAction('update');
        $log->setUserName('monitor@example.com');
        $log->setDescription('entry ' . bin2hex(random_bytes(6)));
        $integrity->writeSigned($log, function () use ($log): void {
            $this->em->persist($log);
            $this->em->flush();
        });

        return $log;
    }
}
