<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Entity\Asset;
use App\Entity\Incident;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Repository\IncidentRepository;
use App\Repository\RiskRepository;
use App\Service\Setup\SetupOrphanRepairService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs against a private in-memory SQLite database (mapping of the real entities, no
 * listeners), so it does not touch the test database.
 */
final class SetupOrphanRepairServiceTest extends KernelTestCase
{
    private Connection $connection;
    private EntityManager $em;
    private SetupOrphanRepairService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $mapped = static::getContainer()->get('doctrine.orm.entity_manager');

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->em = new EntityManager($this->connection, $mapped->getConfiguration());
        (new SchemaTool($this->em))->createSchema(array_map(
            fn (string $class) => $this->em->getClassMetadata($class),
            [Tenant::class, Asset::class, Risk::class, Incident::class],
        ));

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->em);

        $this->service = new SetupOrphanRepairService(
            new AssetRepository($registry),
            new RiskRepository($registry),
            new IncidentRepository($registry),
            $this->em,
        );
    }

    #[Test]
    public function inspectCountsRecordsWithoutTenantAndRisksWithoutAsset(): void
    {
        $tenant = $this->insertTenant('T1');
        $asset = $this->insertAsset(null);
        $this->insertAsset($tenant);
        $this->insertRisk(null, $asset);
        $this->insertRisk($tenant, null);
        $this->insertRisk(null, null);
        $this->insertIncident(null);

        self::assertSame(
            ['assets' => 1, 'risks' => 2, 'incidents' => 1, 'total' => 4, 'risks_without_assets' => 2],
            $this->service->inspect(),
        );
    }

    #[Test]
    public function inspectOnCleanDataReportsZero(): void
    {
        $tenant = $this->insertTenant('T1');
        $this->insertAsset($tenant);

        self::assertSame(
            ['assets' => 0, 'risks' => 0, 'incidents' => 0, 'total' => 0, 'risks_without_assets' => 0],
            $this->service->inspect(),
        );
    }

    #[Test]
    public function assignToTenantSetsOnlyOrphansAndReportsCounts(): void
    {
        $target = $this->insertTenant('target');
        $other = $this->insertTenant('other');
        $this->insertAsset(null);
        $this->insertAsset(null);
        $this->insertAsset($other);
        $this->insertRisk(null, null);
        $this->insertRisk($other, null);
        $this->insertIncident(null);
        $this->insertIncident($other);

        $tenant = $this->em->find(Tenant::class, $target);
        self::assertInstanceOf(Tenant::class, $tenant);

        self::assertSame(['assets' => 2, 'risks' => 1, 'incidents' => 1], $this->service->assignToTenant($tenant));

        foreach (['asset', 'risk', 'incident'] as $table) {
            self::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM $table WHERE tenant_id IS NULL"), $table);
        }
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM asset WHERE tenant_id = ?', [$target]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM asset WHERE tenant_id = ?', [$other]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM risk WHERE tenant_id = ?', [$other]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM incident WHERE tenant_id = ?', [$other]));
    }

    private function insertTenant(string $code): int
    {
        $this->connection->insert('tenant', ['code' => $code, 'name' => $code, 'created_at' => '2027-01-01 00:00:00']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertAsset(?int $tenantId): int
    {
        $this->connection->insert('asset', [
            'name' => 'a', 'asset_type' => 'hardware', 'confidentiality_value' => 1, 'integrity_value' => 1,
            'availability_value' => 1, 'is_dora_relevant' => 0, 'status' => 'active',
            'created_at' => '2027-01-01 00:00:00', 'tenant_id' => $tenantId,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertRisk(?int $tenantId, ?int $assetId): void
    {
        $this->connection->insert('risk', [
            'title' => 'r', 'category' => 'c', 'description' => 'd', 'probability' => 1, 'impact' => 1,
            'status' => 'identified', 'formally_accepted' => 0, 'created_at' => '2027-01-01 00:00:00',
            'tenant_id' => $tenantId, 'asset_id' => $assetId,
        ]);
    }

    private function insertIncident(?int $tenantId): void
    {
        $this->connection->insert('incident', [
            'incident_number' => 'I-' . random_int(1, 999999), 'title' => 'i', 'description' => 'd',
            'category' => 'c', 'status' => 'reported', 'detected_at' => '2027-01-01 00:00:00',
            'data_breach_occurred' => 0, 'cross_border_impact' => 0, 'created_at' => '2027-01-01 00:00:00',
            'tenant_id' => $tenantId,
        ]);
    }
}
