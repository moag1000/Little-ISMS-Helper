<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Repository\TenantRepository;
use App\Service\BackupService;
use App\Service\RestoreService;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Setup wizard step 3: the background part of "restore an uploaded backup".
 *
 * The controller validates the request, starts the job status and detaches the response;
 * this runs afterwards: store the file, restore it, check the result for records without an
 * organisation and write success or failure into the file-based job status (the poller
 * copies the payload into the session). Never throws.
 */
final class SetupBackupRestoreJob
{
    public const JOB = 'restore_upload';

    public function __construct(
        private readonly BackupService $backupService,
        private readonly RestoreService $restoreService,
        private readonly SetupOrphanRepairService $orphanRepairService,
        private readonly TenantRepository $tenantRepository,
        private readonly SetupJobStatusService $jobStatusService,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function run(UploadedFile $file, string $extension, bool $clearBeforeRestore, mixed $adminPassword): void
    {
        try {
            // Save file temporarily
            $backupDir = $this->projectDir . '/var/backups';
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }

            $filename = 'setup_restore_' . date('Y-m-d_H-i-s') . '.' . $extension;
            $filepath = $backupDir . '/' . $filename;
            $file->move($backupDir, $filename);

            $this->logger->info('Starting backup restore from file: ' . $filename);

            $backup = $this->backupService->loadBackupFromFile($filepath);

            $options = [
                'missing_field_strategy' => RestoreService::STRATEGY_USE_DEFAULT,
                'existing_data_strategy' => RestoreService::EXISTING_UPDATE,
                'dry_run' => false,
                'clear_before_restore' => $clearBeforeRestore,
                'admin_password' => $adminPassword,
            ];

            $result = $this->restoreService->restoreFromBackup($backup, $options, null, $filepath);

            // Data quality: records without organisation, risks without asset
            $orphans = $this->orphanRepairService->inspect();

            $restoreResult = [
                'success' => true,
                'statistics' => $result['statistics'],
                'warnings' => $result['warnings'],
            ];

            $hasIssues = false;
            if ($orphans['total'] > 0) {
                $restoreResult['orphaned_entities'] = [
                    'total' => $orphans['total'],
                    'assets' => $orphans['assets'],
                    'risks' => $orphans['risks'],
                    'incidents' => $orphans['incidents'],
                ];
                $restoreResult['tenants'] = $this->tenantRepository->findAll(); // @bounded-load: organisations of the instance
                $hasIssues = true;
            }
            if ($orphans['risks_without_assets'] > 0) {
                $restoreResult['risks_without_assets'] = $orphans['risks_without_assets'];
                $hasIssues = true;
            }

            $message = $hasIssues
                ? 'Backup wiederhergestellt mit Datenqualitäts-Hinweisen.'
                : 'Backup erfolgreich wiederhergestellt.';

            // Hand session-side-effects through file payload — poller copies
            // them into the session before redirect.
            $this->jobStatusService->succeed(self::JOB, $message, [
                'setup_backup_restored' => true,
                'backup_restore_result' => $restoreResult,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Backup restore failed during setup step 3', [
                'error' => $e->getMessage(),
            ]);

            $this->jobStatusService->fail(
                self::JOB,
                'Fehler bei der Wiederherstellung: ' . $e->getMessage(),
                [
                    'backup_restore_result' => [
                        'success' => false,
                        'message' => $e->getMessage(),
                    ],
                ]
            );
        }
    }
}
