#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Fails when the migrated database lacks a table or column the entities map. `migrations:up-to-date` only
 * says that every migration ran, not that it did its work (a skipped table broke 4.2.0). Differences in
 * type, default, index or key names are not reported. Reads only.
 *
 * Usage: APP_ENV=... DATABASE_URL=... php scripts/deployment/check_migrated_columns.php
 */

use App\Kernel;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();

$actual = $em->getConnection()->createSchemaManager()->introspectSchema();
$expected = (new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata());

$missing = [];
$tables = 0;
foreach ($expected->getTables() as $table) {
    ++$tables;
    $name = $table->getName();
    if (!$actual->hasTable($name)) {
        $missing[] = $name . ' (table)';
        continue;
    }
    foreach ($table->getColumns() as $column) {
        if (!$actual->getTable($name)->hasColumn($column->getName())) {
            $missing[] = $name . '.' . $column->getName();
        }
    }
}

if ($tables === 0) {
    fwrite(STDERR, "No mapped tables found: nothing was checked.\n");
    exit(2);
}
if ($missing !== []) {
    fwrite(STDERR, "Missing after all migrations:\n  " . implode("\n  ", $missing) . "\n");
    exit(1);
}
echo "All mapped columns exist ({$tables} tables).\n";
