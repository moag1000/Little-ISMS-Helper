<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\TenantRepository;
use App\Service\BackupService;
use App\Service\RestoreService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:backup:restore',
    description: 'Restore an ISMS backup from a JSON or gzipped backup file.',
)]
class RestoreBackupCommand extends Command
{
    /** Environment variable for --admin-password without a terminal (never a command-line value: shell history). */
    public const string ADMIN_PASSWORD_ENV = 'ISMS_RESTORE_ADMIN_PASSWORD';

    public function __construct(
        private readonly BackupService    $backupService,
        private readonly RestoreService   $restoreService,
        private readonly TenantRepository $tenantRepository,
        private readonly LoggerInterface  $logger,
        #[Autowire('%kernel.project_dir%')]
        private readonly string           $projectDir,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument(
                'filepath',
                InputArgument::REQUIRED,
                'Path to the backup file (.json or .json.gz). Use "-" to read from stdin.'
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulate restore without writing to the database')
            ->addOption('best-effort', null, InputOption::VALUE_NONE, 'Skip failing rows instead of aborting on the first error')
            ->addOption('clear-before-restore', null, InputOption::VALUE_NONE, 'Delete all existing data before restoring')
            ->addOption('skip-entities', null, InputOption::VALUE_REQUIRED, 'Comma-separated list of entity types to skip (e.g. AuditLog,UserSession)')
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Tenant code to scope the restore to a specific tenant')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output machine-readable JSON instead of human-readable text')
            ->addOption(
                'admin-password',
                null,
                InputOption::VALUE_NONE,
                'Set a new password for the admin account after the restore (backups carry no passwords). '
                . 'Asked interactively; without a terminal it is read from ' . self::ADMIN_PASSWORD_ENV . '.'
            );
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $filepath           = (string) $input->getArgument('filepath');
        $dryRun             = (bool) $input->getOption('dry-run');
        $bestEffort         = (bool) $input->getOption('best-effort');
        $clearBeforeRestore = (bool) $input->getOption('clear-before-restore');
        $skipEntitiesRaw    = $input->getOption('skip-entities');
        $tenantCode         = $input->getOption('tenant');
        $jsonOutput         = (bool) $input->getOption('json');

        $skipEntities = [];
        if ($skipEntitiesRaw !== null && $skipEntitiesRaw !== '') {
            $skipEntities = array_filter(array_map('trim', explode(',', $skipEntitiesRaw)));
        }

        // --- Resolve tenant scope ---
        $tenantScope = null;
        if ($tenantCode !== null) {
            $tenantScope = $this->tenantRepository->findOneBy(['code' => $tenantCode]);
            if ($tenantScope === null) {
                $message = sprintf('Tenant with code "%s" not found.', $tenantCode);
                $this->writeError($output, $io, $jsonOutput, $message);
                return Command::FAILURE;
            }
        }

        // --- Resolve file path ---
        $resolvedPath = $filepath;
        if ($filepath !== '-') {
            if (!str_starts_with($filepath, '/')) {
                $resolvedPath = $this->projectDir . '/' . $filepath;
            }
            if (!file_exists($resolvedPath)) {
                // Try the default backups directory
                $backupsDir   = $this->projectDir . '/var/backups/' . basename($filepath);
                $resolvedPath = file_exists($backupsDir) ? $backupsDir : $resolvedPath;
            }
            if (!file_exists($resolvedPath)) {
                $message = sprintf('Backup file not found: %s', $filepath);
                $this->writeError($output, $io, $jsonOutput, $message);
                return Command::FAILURE;
            }
        }

        // --- Load backup ---
        try {
            if ($filepath === '-') {
                $raw = stream_get_contents(STDIN);
                if ($raw === false) {
                    $this->writeError($output, $io, $jsonOutput, 'Failed to read backup from stdin.');
                    return Command::FAILURE;
                }
                $backup = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } else {
                $backup = $this->backupService->loadBackupFromFile($resolvedPath);
            }
        } catch (\Throwable $loadException) {
            $message = sprintf('Failed to load backup: %s', $loadException->getMessage());
            $this->writeError($output, $io, $jsonOutput, $message);
            return Command::FAILURE;
        }

        $adminPassword = null;
        if ((bool) $input->getOption('admin-password')) {
            $adminPassword = $this->adminPassword($input, $io, $filepath === '-');
            if ($adminPassword === null) {
                $this->writeError($output, $io, $jsonOutput, sprintf(
                    'No admin password given (prompt, or %s without a terminal).',
                    self::ADMIN_PASSWORD_ENV,
                ));
                return Command::FAILURE;
            }
        }

        $options = [
            'dry_run'             => $dryRun,
            'best_effort'         => $bestEffort,
            'clear_before_restore' => $clearBeforeRestore,
            'skip_entities'       => array_values($skipEntities),
            'missing_field_strategy' => RestoreService::STRATEGY_USE_DEFAULT,
            'existing_data_strategy' => RestoreService::EXISTING_UPDATE,
        ];
        if ($adminPassword !== null) {
            // Same option the web restore uses (RestoreService → RestoreSecretsHandler).
            $options['admin_password'] = $adminPassword;
        }

        $this->logger->info('RestoreBackup: starting', [
            'filepath'     => $resolvedPath,
            'dry_run'      => $dryRun,
            'best_effort'  => $bestEffort,
            'tenant_scope' => $tenantScope?->getId(),
        ]);

        // --- Execute restore ---
        $startMs = (int) round(microtime(true) * 1000);
        try {
            $result = $this->restoreService->restoreFromBackup($backup, $options, $tenantScope, $filepath === '-' ? null : $resolvedPath);
        } catch (\Throwable $restoreException) {
            $durationMs = (int) round(microtime(true) * 1000) - $startMs;
            $this->logger->error('RestoreBackup: failed', [
                'error'       => $restoreException->getMessage(),
                'duration_ms' => $durationMs,
            ]);
            $this->writeError($output, $io, $jsonOutput, $restoreException->getMessage());
            return Command::FAILURE;
        }
        $durationMs = (int) round(microtime(true) * 1000) - $startMs;

        $failures = $result['failures'] ?? [];
        $success  = $result['success'] ?? false;

        // --- Output ---
        if ($jsonOutput) {
            $output->writeln(json_encode(array_merge($result, [
                'duration_ms' => $durationMs,
                'filepath'    => $resolvedPath,
            ]), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } else {
            $this->renderHumanOutput($io, $result, $failures, $dryRun, $bestEffort, $durationMs);
        }

        $this->logger->info('RestoreBackup: completed', [
            'success'      => $success,
            'dry_run'      => $dryRun,
            'best_effort'  => $bestEffort,
            'failures'     => count($failures),
            'duration_ms'  => $durationMs,
        ]);

        // Exit 0 for full success OR best-effort-partial; Exit 1 only for strict-mode failures
        if (!$success && !$bestEffort) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * The new admin password: hidden prompt (twice) on a terminal, otherwise the
     * environment variable. Stdin carrying the backup ('-') rules out the prompt.
     */
    private function adminPassword(InputInterface $input, SymfonyStyle $io, bool $stdinIsBackup): ?string
    {
        if ($input->isInteractive() && !$stdinIsBackup) {
            $first = (string) $io->askHidden('New admin password');
            $second = (string) $io->askHidden('Repeat the new admin password');
            if ($first === '' || $first !== $second) {
                $io->error('The passwords are empty or do not match.');
                return null;
            }

            return $first;
        }

        $fromEnv = getenv(self::ADMIN_PASSWORD_ENV);

        return is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : null;
    }

    /**
     * Render human-readable restore output via SymfonyStyle.
     *
     * @param array $result    Result from RestoreService::restoreFromBackup()
     * @param array $failures  Failure records (from result['failures'])
     */
    private function renderHumanOutput(
        SymfonyStyle $io,
        array $result,
        array $failures,
        bool $dryRun,
        bool $bestEffort,
        int $durationMs
    ): void {
        $success = $result['success'] ?? false;

        if ($dryRun) {
            $io->info('Dry-run mode — no changes written to the database.');
        }

        if ($success || $bestEffort) {
            if ($failures === []) {
                $io->success(sprintf(
                    'Restore completed successfully in %d ms.',
                    $durationMs
                ));
            } else {
                $io->warning(sprintf(
                    'Restore completed in %d ms with %d skipped row(s) (best-effort mode).',
                    $durationMs,
                    count($failures)
                ));
            }
        } else {
            $io->error(sprintf(
                'Restore failed after %d ms. See logs for details.',
                $durationMs
            ));
        }

        // Statistics table
        $stats = $result['statistics'] ?? [];
        if ($stats !== []) {
            $rows = [];
            foreach ($stats as $entityName => $entityStats) {
                if (!is_array($entityStats)) {
                    continue;
                }
                $rows[] = [
                    $entityName,
                    $entityStats['created'] ?? 0,
                    $entityStats['updated'] ?? 0,
                    $entityStats['skipped'] ?? 0,
                    $entityStats['errors']  ?? 0,
                ];
            }
            if ($rows !== []) {
                $io->table(['Entity', 'Created', 'Updated', 'Skipped', 'Errors'], $rows);
            }
        }

        // Warnings
        $warnings = $result['warnings'] ?? [];
        if ($warnings !== []) {
            $io->section('Warnings');
            foreach ($warnings as $warning) {
                $io->writeln(' <comment>⚠ ' . $warning . '</comment>');
            }
        }

        // Failures (best-effort)
        if ($failures !== []) {
            $io->section(sprintf('Skipped rows (%d)', count($failures)));
            $failureRows = [];
            foreach ($failures as $failure) {
                $failureRows[] = [
                    $failure['entity']        ?? '-',
                    (string) ($failure['row_index'] ?? '-'),
                    (string) ($failure['row_id']    ?? '-'),
                    $failure['error_message'] ?? '-',
                ];
            }
            $io->table(['Entity', 'Row #', 'Row ID', 'Error'], $failureRows);
        }
    }

    /**
     * Output an error in the appropriate format.
     */
    private function writeError(OutputInterface $output, SymfonyStyle $io, bool $jsonOutput, string $message): void
    {
        if ($jsonOutput) {
            $output->writeln(json_encode(['success' => false, 'error' => $message], JSON_THROW_ON_ERROR));
        } else {
            $io->error($message);
        }
    }
}
