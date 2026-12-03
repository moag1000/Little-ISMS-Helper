<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Tests\Support\PhpSourceScanner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S40: every folder below var/ that code writes to is classified. A folder that holds a copy of
 * organisation data (dump, export, backup) needs an owner-only mode and a deletion rule; a new
 * folder fails here until somebody decides which kind it is and writes the reason down.
 */
final class VarFoldersInventoryTest extends TestCase
{
    /** Folders holding copies of organisation data → who deletes them. */
    private const array DATA_COPIES = [
        'quickfix-snapshots' => 'SchemaSnapshotService: 0700/0600, 7 days, app:snapshots:purge',
        'backups' => 'BackupService + app:backup:prune (operator keeps backups on purpose, S19)',
        'uploads' => 'ProtectedUploads: 0750, evidence follows its record',
        'import-uploads' => 'app:import:purge-abandoned (30 days)',
        'exports' => 'download jobs, owner-bound (AsyncJobVoter)',
        'jobs' => 'JobStatusService status files, owner-bound',
        'reports' => 'scheduled report attachments, per run',
        'audit_freezes' => 'audit-freeze PDFs, evidence',
        'audit' => 'audit-log files',
        'data_integrity' => 'data-repair reports',
        'quarantine' => 'rejected uploads',
    ];

    /** Folders without organisation data (runtime state, keys, caches). */
    private const array NO_DATA = [
        'cache' => 'framework cache',
        'log' => 'logs',
        'sessions' => 'sessions',
        'lock' => 'scheduler locks',
        'run' => 'runtime',
        'post-update-state' => 'update fingerprint',
        'setup-token' => 'installer token',
        'setup_complete' => 'setup marker',
        'vapid_keys' => 'push keys',
        'mysql_credentials' => 'operator credentials file',
        'iso_procedures' => 'generated procedure texts',
        'tisax-crosswalk-confirmed' => 'catalogue data',
        'tisax-crosswalk-proposal' => 'catalogue data',
        'browser-coverage' => 'dev tooling',
        'junior-isb-audit' => 'dev tooling',
        'sessions-Permissions' => 'test artefact path',
    ];

    #[Test]
    public function everyVarFolderUsedInSourceIsClassified(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (['src', 'config'] as $dir) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if (!in_array($file->getExtension(), ['php', 'yaml', 'yml'], true)) {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                $source = $file->getExtension() === 'php'
                    ? PhpSourceScanner::withoutComments($source)
                    : PhpSourceScanner::yamlWithoutComments($source);
                if (preg_match_all('#var/([A-Za-z0-9_-]+)#', $source, $m)) {
                    foreach ($m[1] as $name) {
                        $found[$name][] = substr($file->getPathname(), strlen($root) + 1);
                    }
                }
            }
        }

        $known = array_merge(array_keys(self::DATA_COPIES), array_keys(self::NO_DATA));
        $unknown = array_diff_key($found, array_flip($known));
        self::assertSame(
            [],
            array_keys($unknown),
            'New var/ folder: classify it in VarFoldersInventoryTest (data copy → owner-only mode + deletion rule; else reason). Found in: '
                . json_encode($unknown, JSON_UNESCAPED_SLASHES),
        );
    }
}
