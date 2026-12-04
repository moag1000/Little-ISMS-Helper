<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Produces a pre-mutation snapshot of the database so every Quick-Fix
 * schema/data repair has a rollback anchor.
 *
 * Strategy: mysqldump (schema + data) when the binary is available, else the
 * logical BackupService export as a weaker fallback, else a logged skip.
 * Never throws — a missing dump tool must not block an emergency repair, but
 * the operator is warned loudly.
 *
 * A snapshot is a full copy of every organisation (password and token hashes, personal data),
 * so it is treated like evidence (S40): folder 0700, file 0600, kept {@see self::RETENTION_DAYS}
 * days as rollback anchor of the update, then deleted ({@see self::purgeExpired()}, scheduler
 * `app:snapshots:purge` and at the start of every snapshot). Dumps of older versions are
 * tightened and expire the same way.
 */
final class SchemaSnapshotService
{
    /** Rollback window after an update; older snapshots are deleted (erasure requests, retention). */
    public const int RETENTION_DAYS = 7;

    public function __construct(
        private readonly Connection $connection,
        private readonly BackupService $backupService,
        private readonly AuditLogger $auditLogger,
        #[Autowire('%kernel.project_dir%/var/quickfix-snapshots')]
        private readonly string $snapshotDir,
        #[Autowire('mysqldump')]
        private readonly string $mysqldumpBinary = 'mysqldump',
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
    ) {
    }

    /**
     * @return array{method: 'mysqldump'|'logical'|'skipped', path: ?string, warning: ?string}
     */
    public function snapshot(string $reason): array
    {
        // No snapshot under automated tests: the in-request job runner executes
        // jobs synchronously under the CLI SAPI, so a real mysqldump/logical
        // export would run (and block) inside the test process. Functional tests
        // roll back their own transactions, so there is nothing to anchor.
        if ($this->environment === 'test') {
            return ['method' => 'skipped', 'path' => null, 'warning' => 'snapshot skipped in test environment'];
        }

        $this->purgeExpired();
        $this->prepareDir();
        $stamp = (new \DateTimeImmutable())->format('Ymd_His');
        $params = $this->connection->getParams();
        $driver = (string) ($params['driver'] ?? '');

        // 1. mysqldump (MySQL/MariaDB only)
        if (str_contains($driver, 'mysql')) {
            $dumpPath = sprintf('%s/snap_%s.sql', $this->snapshotDir, $stamp);
            $dumped = $this->tryMysqldump($params, $dumpPath);
            if ($dumped) {
                @chmod($dumpPath, 0600);
                $this->auditLogger->logCustom(
                    'admin.schema.snapshot.created',
                    'Doctrine',
                    null,
                    null,
                    ['method' => 'mysqldump', 'path' => $dumpPath, 'reason' => $reason],
                    sprintf('Quick-Fix snapshot (mysqldump) before %s -> %s', $reason, $dumpPath),
                );
                return ['method' => 'mysqldump', 'path' => $dumpPath, 'warning' => null];
            }
        }

        // 2. Logical fallback
        try {
            $backup = $this->backupService->createBackup();
            $path = $this->moveIntoSnapshotDir(
                $this->backupService->saveBackupToFile($backup, sprintf('quickfix_logical_%s.json', $stamp)),
            );
            $this->auditLogger->logCustom(
                'admin.schema.snapshot.created',
                'Doctrine',
                null,
                null,
                ['method' => 'logical', 'path' => $path, 'reason' => $reason],
                sprintf('Quick-Fix snapshot (logical export) before %s -> %s', $reason, $path),
            );
            return ['method' => 'logical', 'path' => $path, 'warning' => 'mysqldump unavailable - logical export only (no schema DDL captured)'];
        } catch (\Throwable $e) {
            $warning = sprintf('No snapshot taken before %s - mysqldump unavailable and logical export failed: %s', $reason, $e->getMessage());
            $this->auditLogger->logCustom(
                'admin.schema.snapshot.skipped',
                'Doctrine',
                null,
                null,
                ['reason' => $reason, 'error' => $e->getMessage()],
                'CRITICAL: ' . $warning,
            );
            return ['method' => 'skipped', 'path' => null, 'warning' => $warning];
        }
    }

    /**
     * Deletes snapshots older than the retention window (also the logical fallbacks that older
     * versions left in var/backups) and tightens what stays. Never throws.
     *
     * @return int number of deleted files
     */
    public function purgeExpired(?int $now = null): int
    {
        $cutoff = ($now ?? time()) - self::RETENTION_DAYS * 86400;
        $deleted = 0;
        $files = array_merge(
            glob($this->snapshotDir . '/*') ?: [],
            glob(dirname($this->snapshotDir) . '/backups/quickfix_logical_*') ?: [],
        );
        foreach ($files as $file) {
            if (!is_file($file) || is_link($file)) {
                continue;
            }
            if ((int) @filemtime($file) < $cutoff) {
                if (@unlink($file)) {
                    ++$deleted;
                }
                continue;
            }
            @chmod($file, 0600);
        }
        if (is_dir($this->snapshotDir)) {
            @chmod($this->snapshotDir, 0700);
        }

        return $deleted;
    }

    private function prepareDir(): void
    {
        if (!is_dir($this->snapshotDir)) {
            @mkdir($this->snapshotDir, 0700, true);
        }
        @chmod($this->snapshotDir, 0700);
    }

    /** The logical export is written to var/backups (0755, never pruned): move it next to the dumps. */
    private function moveIntoSnapshotDir(string $path): string
    {
        $target = $this->snapshotDir . '/' . basename($path);
        if ($path === $target) {
            return $path;
        }
        if (@rename($path, $target) || (@copy($path, $target) && @unlink($path))) {
            @chmod($target, 0600);

            return $target;
        }
        @chmod($path, 0600);

        return $path;
    }

    /** @param array<string,mixed> $params */
    private function tryMysqldump(array $params, string $outPath): bool
    {
        $host = (string) ($params['host'] ?? '127.0.0.1');
        $port = (string) ($params['port'] ?? '3306');
        $db = (string) ($params['dbname'] ?? '');
        $user = (string) ($params['user'] ?? '');
        $pass = (string) ($params['password'] ?? '');
        if ($db === '') {
            return false;
        }

        $process = new Process([
            $this->mysqldumpBinary,
            '--host=' . $host,
            '--port=' . $port,
            '--user=' . $user,
            '--single-transaction',
            '--routines',
            '--result-file=' . $outPath,
            $db,
        ], env: ['MYSQL_PWD' => $pass]); // password via env, never on the cmdline
        $process->setTimeout(120);

        // The child inherits the umask: the file is born 0600, there is no readable moment.
        $oldUmask = umask(0077);
        try {
            $process->run();
        } catch (\Throwable) {
            return false;
        } finally {
            umask($oldUmask);
        }

        return $process->isSuccessful() && is_file($outPath) && filesize($outPath) > 0;
    }
}
