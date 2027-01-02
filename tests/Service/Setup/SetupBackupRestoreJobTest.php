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
use App\Repository\TenantRepository;
use App\Service\BackupService;
use App\Service\RestoreService;
use App\Service\Setup\SetupBackupRestoreJob;
use App\Service\Setup\SetupJobStatusService;
use App\Service\Setup\SetupOrphanRepairService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The background part of the setup restore upload: file handling, restore options,
 * data-quality hints and the success/failure status the poller reads.
 * Orphan detection runs against a private in-memory SQLite (real entity mappings).
 */
#[AllowMockObjectsWithoutExpectations]
final class SetupBackupRestoreJobTest extends KernelTestCase
{
    private string $dir;
    private Connection $connection;
    private MockObject $backupService;
    private MockObject $restoreService;
    private SetupJobStatusService $status;
    private SetupBackupRestoreJob $job;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->dir = sys_get_temp_dir() . '/brj_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        $mapped = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $em = new EntityManager($this->connection, $mapped->getConfiguration());
        (new SchemaTool($em))->createSchema(array_map(
            fn (string $class) => $em->getClassMetadata($class),
            [Tenant::class, Asset::class, Risk::class, Incident::class],
        ));
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->dir);
        $this->status = new SetupJobStatusService($kernel);

        $this->backupService = $this->createMock(BackupService::class);
        $this->restoreService = $this->createMock(RestoreService::class);
        $tenants = $this->createStub(TenantRepository::class);
        $tenants->method('findAll')->willReturn([]);

        $this->job = new SetupBackupRestoreJob(
            $this->backupService,
            $this->restoreService,
            new SetupOrphanRepairService(new AssetRepository($registry), new RiskRepository($registry), new IncidentRepository($registry), $em),
            $tenants,
            $this->status,
            new NullLogger(),
            $this->dir,
        );
    }

    protected function tearDown(): void
    {
        foreach ([$this->dir . '/var/backups', $this->dir . '/var/cache/setup_jobs'] as $d) {
            foreach (glob($d . '/*') ?: [] as $f) {
                @unlink($f);
            }
        }
        foreach ([$this->dir . '/var/backups', $this->dir . '/var/cache/setup_jobs', $this->dir . '/var/cache', $this->dir . '/var', $this->dir] as $d) {
            @rmdir($d);
        }
    }

    #[Test]
    public function cleanRestoreStoresFileUsesOptionsAndReportsSuccess(): void
    {
        $upload = $this->upload();
        $this->backupService->expects(self::once())->method('loadBackupFromFile')
            ->with(self::stringContains('/var/backups/setup_restore_'))->willReturn(['data' => 1]);
        $this->restoreService->expects(self::once())->method('restoreFromBackup')
            ->with(
                ['data' => 1],
                self::callback(static fn (array $o): bool => $o['clear_before_restore'] === false
                    && $o['admin_password'] === 'pw'
                    && $o['dry_run'] === false
                    && $o['existing_data_strategy'] === RestoreService::EXISTING_UPDATE
                    && $o['missing_field_strategy'] === RestoreService::STRATEGY_USE_DEFAULT),
                null,
                self::stringContains('/var/backups/setup_restore_'),
            )->willReturn(['statistics' => ['asset' => 3], 'warnings' => ['w']]);

        $this->job->run($upload, 'json', false, 'pw');

        $state = $this->status->read(SetupBackupRestoreJob::JOB);
        self::assertSame('success', $state['status']);
        self::assertSame('Backup erfolgreich wiederhergestellt.', $state['message']);
        self::assertTrue($state['payload']['setup_backup_restored']);
        self::assertSame(['success' => true, 'statistics' => ['asset' => 3], 'warnings' => ['w']], $state['payload']['backup_restore_result']);
        self::assertCount(1, glob($this->dir . '/var/backups/setup_restore_*.json') ?: []);
    }

    #[Test]
    public function orphansAndRisksWithoutAssetAreReportedAsHints(): void
    {
        $this->connection->insert('risk', [
            'title' => 'r', 'category' => 'c', 'description' => 'd', 'probability' => 1, 'impact' => 1,
            'status' => 'identified', 'formally_accepted' => 0, 'created_at' => '2027-01-01 00:00:00',
        ]);
        $this->backupService->method('loadBackupFromFile')->willReturn([]);
        $this->restoreService->method('restoreFromBackup')->willReturn(['statistics' => [], 'warnings' => []]);

        $this->job->run($this->upload(), 'json', true, '');

        $state = $this->status->read(SetupBackupRestoreJob::JOB);
        self::assertSame('success', $state['status']);
        self::assertSame('Backup wiederhergestellt mit Datenqualitäts-Hinweisen.', $state['message']);
        $result = $state['payload']['backup_restore_result'];
        self::assertSame(['total' => 1, 'assets' => 0, 'risks' => 1, 'incidents' => 0], $result['orphaned_entities']);
        self::assertSame(1, $result['risks_without_assets']);
        self::assertSame([], $result['tenants']);
    }

    #[Test]
    public function failingRestoreIsReportedAsFailedStatusAndDoesNotThrow(): void
    {
        $this->backupService->method('loadBackupFromFile')->willReturn([]);
        $this->restoreService->method('restoreFromBackup')->willThrowException(new \RuntimeException('boom'));

        $this->job->run($this->upload(), 'json', true, '');

        $state = $this->status->read(SetupBackupRestoreJob::JOB);
        self::assertSame('failed', $state['status']);
        self::assertSame('Fehler bei der Wiederherstellung: boom', $state['message']);
        self::assertSame(['success' => false, 'message' => 'boom'], $state['payload']['backup_restore_result']);
        self::assertArrayNotHasKey('setup_backup_restored', $state['payload']);
    }

    private function upload(): UploadedFile
    {
        $path = $this->dir . '/upload.json';
        file_put_contents($path, '{}');

        return new UploadedFile($path, 'backup.json', null, null, true);
    }
}
