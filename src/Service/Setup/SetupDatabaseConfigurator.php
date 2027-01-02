<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Service\DatabaseTestService;
use App\Service\EnvironmentWriter;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Setup wizard step 2: test the submitted database settings, write them to `.env.local`
 * and create the database if needed.
 *
 * Touches neither session nor flash bag: the controller applies the returned flashes in
 * order, stores `testResult` and `session` and redirects to step 3 on success, else back
 * to step 2.
 */
final class SetupDatabaseConfigurator
{
    public function __construct(
        private readonly DatabaseTestService $databaseTestService,
        private readonly EnvironmentWriter $environmentWriter,
        private readonly DatabaseProvisioner $databaseProvisioner,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, mixed> $config validated form data
     * @return array{
     *   success: bool,
     *   flashes: list<array{0: string, 1: string}>,
     *   testResult: array<string, mixed>|null,
     *   session: array<string, mixed>
     * } testResult = what the form shows after the redirect; session = keys to set on success
     */
    public function configure(array $config, bool $isDockerStandalone): array
    {
        // Docker standalone: empty password → the auto-generated one; no socket → the bundled one
        if ($isDockerStandalone && empty($config['password'])) {
            $config['password'] = $this->databaseProvisioner->getDockerMysqlPassword();
        }
        if ($isDockerStandalone && empty($config['unixSocket'])) {
            $config['unixSocket'] = SetupDatabaseDefaultsResolver::DOCKER_SOCKET;
        }

        $testResult = $this->databaseTestService->testConnection($config);

        if (!$testResult['success']) {
            return [
                'success' => false,
                'flashes' => [['error', $testResult['message'] ?? $this->translator->trans('setup.database.test_failed', [], 'messages')]],
                'testResult' => $testResult,
                'session' => [],
            ];
        }

        $flashes = [];
        // Existing tables: warn the user
        $existingTables = $this->databaseTestService->checkExistingTables($config);
        if ($existingTables['has_tables']) {
            $flashes[] = ['warning', $this->translator->trans('setup.database.existing_tables', [
                '%count%' => $existingTables['count'],
                '%tables%' => implode(', ', array_slice($existingTables['tables'], 0, 5)),
            ], 'messages')];
        }

        try {
            $this->environmentWriter->ensureAppSecret();
            $this->environmentWriter->writeDatabaseConfig($config);

            if ($testResult['create_needed'] ?? false) {
                $createResult = $this->databaseTestService->createDatabaseIfNotExists($config);
                if (!$createResult['success']) {
                    $flashes[] = ['error', $createResult['message']];

                    return ['success' => false, 'flashes' => $flashes, 'testResult' => $testResult, 'session' => []];
                }
            }

            $flashes[] = ['success', $this->translator->trans('setup.database.config_saved', [], 'messages')];

            return [
                'success' => true,
                'flashes' => $flashes,
                'testResult' => null,
                'session' => [
                    'setup_database_configured' => true,
                    'setup_db_type' => $config['type'],
                    'setup_db_host' => $config['host'],
                    'setup_db_port' => $config['port'],
                    'setup_db_name' => $config['name'],
                    'setup_db_user' => $config['user'],
                    'setup_db_password' => $config['password'],
                    'setup_db_socket' => $config['unixSocket'] ?? null,
                ],
            ];
        } catch (RuntimeException $e) {
            // File system errors (permissions, disk full, etc.)
            if (str_contains($e->getMessage(), 'Failed to write') || str_contains($e->getMessage(), 'Failed to rename')) {
                $flashes[] = ['error', $this->translator->trans('setup.database.write_failed', [
                    '%error%' => $e->getMessage(),
                    '%hint%' => 'Please check file permissions for .env.local and ensure sufficient disk space.',
                ], 'messages')];
            } else {
                $flashes[] = ['error', $this->translator->trans('setup.database.config_failed', [], 'messages') . ': ' . $e->getMessage()];
            }
        } catch (\Throwable $e) {
            $flashes[] = ['error', $this->translator->trans('setup.database.config_failed', [], 'messages') . ': ' . $e->getMessage()];
        }

        return ['success' => false, 'flashes' => $flashes, 'testResult' => null, 'session' => []];
    }
}
