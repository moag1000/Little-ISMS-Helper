<?php

declare(strict_types=1);

namespace App\Service\Setup;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Setup wizard step 3 ("create schema" and "start without a backup"): the background part that creates the
 * fresh database schema and writes success or failure into the file-based job status
 * 'schema_create' (the poller copies the payload into the session). Never throws.
 *
 * The controller validates the request, starts the status, releases the session and
 * detaches the response before calling this.
 */
final class SetupFreshSchemaJob
{
    public const JOB = 'schema_create';

    public function __construct(
        private readonly DatabaseProvisioner $databaseProvisioner,
        private readonly SetupJobStatusService $jobStatusService,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function run(): void
    {
        try {
            $this->logger->info('Schema create: Starting fresh database setup');
            // runFreshSchemaInstall() already does a batched DROP (single multi-
            // statement, ~1 RTT) before creating the schema, so no separate
            // drop-and-recreate step runs here (it cost ~150 round-trips on a second connection).
            $this->logger->info('Schema create: Running fresh-install schema-create');
            $migrationResult = $this->databaseProvisioner->runFreshSchemaInstall();
            $this->logger->info('Schema create: Schema-install result', [
                'success' => $migrationResult['success'],
                'message' => $migrationResult['message'],
                'timings' => $migrationResult['timings'] ?? null,
            ]);

            if (!$migrationResult['success']) {
                $this->logger->error('Schema create: Migration failed', ['result' => $migrationResult]);
                $this->jobStatusService->fail(self::JOB, $migrationResult['message']);
            } else {
                $this->logger->info('Schema create: Migration successful');
                $this->jobStatusService->succeed(
                    self::JOB,
                    $this->translator->trans('setup.database.schema_created', [], 'setup'),
                    ['setup_schema_created' => true]
                );
            }
        } catch (\Throwable $e) {
            $this->logger->error('Schema create: Exception', [
                'error' => $e->getMessage(),
                'type' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            $this->jobStatusService->fail(self::JOB, $e->getMessage());
        }
    }
}
