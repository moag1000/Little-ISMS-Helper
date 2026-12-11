<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AuditLogger;
use App\Service\SchemaHealthService;
use App\Service\SchemaMaintenanceService;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\AvailableMigrationsSet;
use Doctrine\Migrations\Metadata\ExecutedMigration;
use Doctrine\Migrations\Metadata\ExecutedMigrationsList;
use Doctrine\Migrations\Metadata\Storage\MetadataStorage;
use Doctrine\Migrations\MigrationsRepository;
use Doctrine\Migrations\Version\Version;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SchemaMaintenanceService::markMigrationAsExecuted().
 *
 * Uses concrete Doctrine Migrations value-objects (AvailableMigration,
 * ExecutedMigration, Version) which are final and cannot be mocked.
 * AbstractMigration is mocked because it is abstract.
 *
 * Covers:
 * - Unknown version (not in file-system list) → success=false
 * - Already-executed version (idempotent) → success=true, no INSERT
 * - Valid pending version → success=true, INSERT called on connection
 * - Connection error → success=false with error message
 */
class SchemaMaintenanceServiceForceMarkTest extends TestCase
{
    private const VERSION_STRING = 'App\\Migrations\\Version20991231000000';

    private Stub&SchemaHealthService $schemaHealthService;
    private Stub&DependencyFactory $dependencyFactory;
    private Stub&AuditLogger $auditLogger;
    private Stub&MigrationsRepository $migrationRepository;
    private Stub&MetadataStorage $metadataStorage;
    private Stub&Connection $connection;
    private Stub&ManagerRegistry $managerRegistry;
    private SchemaMaintenanceService $service;

    protected function setUp(): void
    {
        $this->schemaHealthService = $this->createStub(SchemaHealthService::class);
        $this->auditLogger = $this->createStub(AuditLogger::class);
        $this->migrationRepository = $this->createStub(MigrationsRepository::class);
        $this->metadataStorage = $this->createStub(MetadataStorage::class);
        $this->connection = $this->createStub(Connection::class);

        $this->managerRegistry = $this->createStub(ManagerRegistry::class);

        $this->buildService();
    }

    /**
     * (Re)wires the service from the current doubles; a test that needs
     * expectations swaps one property for a mock first.
     */
    private function buildService(): void
    {
        $this->dependencyFactory = $this->createStub(DependencyFactory::class);
        $this->dependencyFactory
            ->method('getMigrationRepository')
            ->willReturn($this->migrationRepository);
        $this->dependencyFactory
            ->method('getMetadataStorage')
            ->willReturn($this->metadataStorage);
        $this->dependencyFactory
            ->method('getConnection')
            ->willReturn($this->connection);

        $this->service = new SchemaMaintenanceService(
            $this->schemaHealthService,
            $this->dependencyFactory,
            $this->auditLogger,
            $this->managerRegistry,
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeAvailableSet(string ...$versionStrings): AvailableMigrationsSet
    {
        $items = [];
        foreach ($versionStrings as $vs) {
            // AbstractMigration is abstract — createMock() creates a concrete sub-class.
            $abstractMigration = $this->createStub(AbstractMigration::class);
            $items[] = new AvailableMigration(new Version($vs), $abstractMigration);
        }
        return new AvailableMigrationsSet($items);
    }

    private function makeExecutedList(string ...$versionStrings): ExecutedMigrationsList
    {
        $items = [];
        foreach ($versionStrings as $vs) {
            $items[] = new ExecutedMigration(new Version($vs));
        }
        return new ExecutedMigrationsList($items);
    }

    /**
     * Arrange the "known + not-yet-executed" state so markMigrationAsExecuted()
     * reaches the INSERT: the migration repo lists $version, and the metadata
     * storage reports an empty executed list.
     */
    private function primeKnownPendingVersion(string $version): void
    {
        $this->migrationRepository
            ->method('getMigrations')
            ->willReturn($this->makeAvailableSet($version));

        $this->metadataStorage
            ->method('getExecutedMigrations')
            ->willReturn($this->makeExecutedList());

        $this->metadataStorage->method('ensureInitialized');
    }

    // -------------------------------------------------------------------------
    // Tests
    // -------------------------------------------------------------------------

    #[Test]
    public function markMigrationAsExecuted_withUnknownVersion_returnsFailure(): void
    {
        // Arrange: file system has no migrations
        $this->migrationRepository
            ->method('getMigrations')
            ->willReturn($this->makeAvailableSet());

        $this->metadataStorage->method('ensureInitialized');

        // Act
        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        // Assert
        self::assertFalse($result['success']);
        self::assertStringContainsString('not found in migration list', (string) $result['error']);
        self::assertSame(self::VERSION_STRING, $result['version']);
    }

    #[Test]
    public function markMigrationAsExecuted_withAlreadyExecutedVersion_returnsSuccessWithoutInsert(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connection = $connection;
        $this->buildService();

        // Arrange: version exists in fs + already in executed list
        $this->migrationRepository
            ->method('getMigrations')
            ->willReturn($this->makeAvailableSet(self::VERSION_STRING));

        $this->metadataStorage
            ->method('getExecutedMigrations')
            ->willReturn($this->makeExecutedList(self::VERSION_STRING));

        $this->metadataStorage->method('ensureInitialized');

        // INSERT must NOT be called
        $connection
            ->expects(self::never())
            ->method('insert');

        // Act
        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        // Assert
        self::assertTrue($result['success']);
        self::assertNull($result['error']);
        self::assertSame(self::VERSION_STRING, $result['version']);
    }

    #[Test]
    public function markMigrationAsExecuted_withValidPendingVersion_insertsAndReturnsSuccess(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connection = $connection;
        $auditLogger = $this->createMock(AuditLogger::class);
        $this->auditLogger = $auditLogger;
        $this->buildService();

        // Arrange: version on fs, NOT yet executed
        $this->primeKnownPendingVersion(self::VERSION_STRING);

        // After the INSERT, verify-before-mark calls getEntityVsDbDrift() →
        // schemaHealthService->validate(). Stub a clean payload (no drift) so
        // the happy path falls through to success.
        $this->schemaHealthService->method('validate')->willReturn([
            'mapping_in_sync' => true,
            'database_in_sync' => true,
            'mapping_errors' => [],
            'pending_sql' => [],
            'pending_migrations' => [],
            'overall_status' => 'healthy',
        ]);

        // INSERT must be called with correct data
        $connection
            ->expects(self::once())
            ->method('insert')
            ->with(
                'doctrine_migration_versions',
                self::callback(static function (array $data): bool {
                    return $data['version'] === self::VERSION_STRING
                        && isset($data['executed_at'])
                        && $data['execution_time'] === 0;
                }),
            );

        // Audit log must fire with correct event name
        $auditLogger
            ->expects(self::once())
            ->method('logCustom')
            ->with(
                'admin.schema.force_mark_executed',
                self::anything(),
                self::anything(),
                self::anything(),
                self::callback(static fn (array $ctx): bool => isset($ctx['version']) && $ctx['version'] === self::VERSION_STRING),
                self::anything(),
            );

        // Act
        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        // Assert
        self::assertTrue($result['success']);
        self::assertNull($result['error']);
        self::assertSame(self::VERSION_STRING, $result['version']);
    }

    #[Test]
    public function markMigrationAsExecuted_whenConnectionThrows_returnsFailure(): void
    {
        // Arrange: version on fs, not executed — but DB write fails
        $this->primeKnownPendingVersion(self::VERSION_STRING);

        $this->connection
            ->method('insert')
            ->willThrowException(new \RuntimeException('Simulated DB error'));

        // Act
        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        // Assert
        self::assertFalse($result['success']);
        self::assertStringContainsString('Simulated DB error', (string) $result['error']);
        self::assertSame(self::VERSION_STRING, $result['version']);
    }

    #[Test]
    public function refusesMarkWhenAdditiveDriftRemains(): void
    {
        $this->primeKnownPendingVersion(self::VERSION_STRING);
        $this->schemaHealthService->method('validate')->willReturn([
            'mapping_in_sync' => true,
            'database_in_sync' => false,
            'mapping_errors' => [],
            'pending_sql' => ['ALTER TABLE widget ADD COLUMN gadget INT'],
            'pending_migrations' => [],
            'overall_status' => 'warning',
        ]);
        $ops = [];
        $this->connection->method('insert')->willReturnCallback(function (...$a) use (&$ops) {
            $ops[] = 'insert';
            return 1;
        });
        $this->connection->method('delete')->willReturnCallback(function (...$a) use (&$ops) {
            $ops[] = 'delete';
            return 1;
        });

        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        self::assertFalse($result['success']);
        self::assertStringContainsString('drift', strtolower((string) $result['error']));
        self::assertSame(['insert', 'delete'], $ops, 'INSERT must be rolled back when drift remains');
    }

    #[Test]
    public function marksWhenNoAdditiveDriftRemains(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connection = $connection;
        $this->buildService();
        $this->primeKnownPendingVersion(self::VERSION_STRING);
        $this->schemaHealthService->method('validate')->willReturn([
            'mapping_in_sync' => true,
            'database_in_sync' => true,
            'mapping_errors' => [],
            'pending_sql' => [],
            'pending_migrations' => [],
            'overall_status' => 'healthy',
        ]);
        $inserted = false;
        $connection->method('insert')->willReturnCallback(function (...$a) use (&$inserted) {
            $inserted = true;
            return 1;
        });
        $connection->expects(self::never())->method('delete');

        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING);

        self::assertTrue($result['success']);
        self::assertTrue($inserted);
    }

    #[Test]
    public function verifyFalseSkipsDriftCheckAndMarks(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connection = $connection;
        $shs = $this->createMock(SchemaHealthService::class);
        $this->schemaHealthService = $shs;
        $this->buildService();
        $this->primeKnownPendingVersion(self::VERSION_STRING);
        // validate() would report drift, but verify:false must NOT consult it.
        $shs->expects(self::never())->method('validate');
        $inserted = false;
        $connection->method('insert')->willReturnCallback(function (...$a) use (&$inserted) {
            $inserted = true;
            return 1;
        });
        $connection->expects(self::never())->method('delete');

        $result = $this->service->markMigrationAsExecuted(self::VERSION_STRING, verify: false);

        self::assertTrue($result['success']);
        self::assertTrue($inserted);
    }
}
