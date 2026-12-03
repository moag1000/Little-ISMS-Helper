<?php

declare(strict_types=1);

// What the setup redirect looks at, without a web server (printed by up.sh): the lock files and the `users` table
// through the same schema-manager call as SetupRequiredSubscriber.
require dirname(__DIR__, 3) . '/vendor/autoload.php';

$root = dirname(__DIR__, 3);
foreach (['var/setup_complete.lock', 'config/setup_complete.lock'] as $lock) {
    echo $lock, ': ', is_file($root . '/' . $lock) ? 'present' : 'missing', "\n";
}
try {
    $connection = Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql']))->parse((string) getenv('DATABASE_URL')));
    echo 'tablesExist(users): ', var_export($connection->createSchemaManager()->tablesExist(['users']), true), "\n";
} catch (Throwable $e) {
    echo 'schema manager failed: ', $e::class, ': ', $e->getMessage(), "\n";
}
