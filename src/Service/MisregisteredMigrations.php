<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Six migrations lived in files named differently from their class. The setup wizard recorded file names as
 * executed, Doctrine looks for class names: on every installation made by the wizard these six counted as
 * pending and each update stopped at "Duplicate column". The files are renamed
 * (`MigrationFileNamesTest` keeps it that way); this corrects the rows of installations that already exist,
 * before anything executes migrations.
 */
final class MisregisteredMigrations
{
    private const string PREFIX = 'DoctrineMigrations\\';

    /** @var array<string, string> recorded file name => class name */
    public const array RENAMED = [
        'Version20260507201904_t31_sprint1_norm_fields' => 'Version20260507201904',
        'Version20260507233715_t31_sprint2_norm_fields' => 'Version20260507233715',
        'Version20260507234426_t31_sprint3_classifiers' => 'Version20260507234426',
        'Version20260507235217_t31_sprint4_support_clauses' => 'Version20260507235217',
        'Version20260508000553_t31_sprint6_7_control_risk_supplier' => 'Version20260508000553',
        'Version20260508001342_t31_sprint8_threat_intel_fair' => 'Version20260508001342',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function beforeConsoleMigrate(ConsoleCommandEvent $event): void
    {
        if (in_array($event->getCommand()?->getName(), [
            'doctrine:migrations:migrate',
            'doctrine:migrations:up-to-date',
        ], true)) {
            $this->repair();
        }
    }

    /** @return int rows corrected */
    public function repair(): int
    {
        try {
            $recorded = $this->connection->fetchFirstColumn(
                "SELECT version FROM doctrine_migration_versions",
            );
        } catch (\Doctrine\DBAL\Exception) {
            return 0; // no database or no version table yet: nothing was recorded wrongly
        }

        $corrected = 0;
        foreach (self::RENAMED as $file => $class) {
            if (!in_array(self::PREFIX . $file, $recorded, true)) {
                continue;
            }
            $right = ['version' => self::PREFIX . $class];
            $wrong = ['version' => self::PREFIX . $file];
            $exists = $this->connection->fetchOne(
                'SELECT 1 FROM doctrine_migration_versions WHERE version = ?',
                [$right['version']],
            ) !== false;
            $corrected += (int) ($exists
                ? $this->connection->delete('doctrine_migration_versions', $wrong)
                : $this->connection->update('doctrine_migration_versions', $right, $wrong));
        }

        return $corrected;
    }
}
