#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Keeps fixtures/installation_defaults.json (rows the setup wizard seeds) equal to what the migration
 * chain writes into an empty database. Run against a database that was migrated from zero and not used.
 *
 * Usage: DATABASE_URL=... php scripts/deployment/installation_defaults.php --check|--write
 */

use App\Kernel;
use App\Service\Setup\InstallationDefaults;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

$mode = $argv[1] ?? '';
if (!in_array($mode, ['--check', '--write'], true)) {
    fwrite(STDERR, "Usage: installation_defaults.php --check|--write\n");
    exit(2);
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', false);
$kernel->boot();
$connection = $kernel->getContainer()->get('doctrine')->getConnection();
$defaults = new InstallationDefaults($connection, $root);

// A migration may fill a table nobody thought of: every non-empty table is either exported or excluded by name.
$unknown = [];
foreach ($connection->createSchemaManager()->listTableNames() as $table) {
    if (isset(InstallationDefaults::TABLES[$table]) || isset(InstallationDefaults::NOT_EXPORTED[$table])) {
        continue;
    }
    if ($connection->fetchOne(sprintf('SELECT 1 FROM %s', $connection->quoteSingleIdentifier($table))) !== false) {
        $unknown[] = $table;
    }
}
if ($unknown !== []) {
    fwrite(STDERR, 'Migrations fill tables the setup wizard leaves empty: ' . implode(', ', $unknown)
        . "\nAdd them to InstallationDefaults::TABLES (or NOT_EXPORTED with a reason).\n");
    exit(1);
}

$export = $defaults->export();
if (array_filter($export) === []) {
    fwrite(STDERR, "No rows found: this database was not built by the migrations.\n");
    exit(2);
}
$json = json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
$file = $root . '/' . InstallationDefaults::FILE;

if ($mode === '--write') {
    file_put_contents($file, $json);
} elseif ((string) @file_get_contents($file) !== $json) {
    foreach ($export as $table => $rows) {
        if ($rows !== ($defaults->file()[$table] ?? null)) {
            fwrite(STDERR, "Differs from the migrations: {$table}\n");
        }
    }
    fwrite(STDERR, "The setup wizard would seed other rows than the migrations write. Export again with --write.\n");
    exit(1);
}
foreach ($export as $table => $rows) {
    printf("%-28s %d\n", $table, count($rows));
}
