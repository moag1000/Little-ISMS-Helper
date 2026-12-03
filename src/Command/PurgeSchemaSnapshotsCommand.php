<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\SchemaSnapshotService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the pre-update database snapshots after their rollback window
 * ({@see SchemaSnapshotService::RETENTION_DAYS}) — scheduler, daily. Operators need not call it.
 */
#[AsCommand(
    name: 'app:snapshots:purge',
    description: 'Delete expired database snapshots of the Quick-Fix and update steps',
)]
final class PurgeSchemaSnapshotsCommand
{
    public function __construct(
        private readonly SchemaSnapshotService $snapshots,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(sprintf('Deleted %d expired snapshot(s).', $this->snapshots->purgeExpired()));

        return Command::SUCCESS;
    }
}
