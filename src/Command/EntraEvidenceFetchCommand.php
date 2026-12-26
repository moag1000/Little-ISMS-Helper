<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\TenantRepository;
use App\Service\Evidence\Entra\EntraEvidenceRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Monthly retrieval of the Entra evidence (scheduler, App\Schedule::COMMAND_TASKS). Only organisations that switched
 * the adapter on and completed its setup are touched; the result is an ordinary evidence offer in the suggestion queue.
 */
#[AsCommand(
    name: 'app:evidence:entra-fetch',
    description: 'Fetch the Entra MFA registration for organisations that switched the adapter on (offers evidence, changes nothing)',
)]
class EntraEvidenceFetchCommand
{
    public function __construct(
        private readonly TenantRepository $tenants,
        private readonly EntraEvidenceRunner $runner,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $failed = false;
        foreach ($this->tenants->findActive() as $tenant) {
            $outcome = $this->runner->run($tenant);
            if ($outcome['status'] === 'not_ready') {
                continue;
            }
            $io->writeln(sprintf('%s: %s%s', (string) $tenant->getName(), $outcome['status'], isset($outcome['error']) ? ' (' . $outcome['error'] . ')' : ''));
            $failed = $failed || in_array($outcome['status'], ['error', 'no_control'], true);
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
