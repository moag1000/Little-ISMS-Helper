<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Command\LoadIso22301RequirementsCommand;
use App\Entity\ComplianceFramework;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Re-reads the ISO-22301 requirement catalogue after a deploy (post-update step, no command line), so the
 * clause titles of the 2019 edition and the new clause 8.3.2 reach instances that loaded the framework
 * earlier. Never loads the framework itself. Runs after the renumbering migration; fulfilment data is not touched.
 */
final class Iso22301RequirementCatalogueRefresh
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoadIso22301RequirementsCommand $loader,
    ) {
    }

    /** @return bool whether the catalogue was refreshed */
    public function refresh(): bool
    {
        $framework = $this->entityManager->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'ISO-22301']);
        if (!$framework instanceof ComplianceFramework) {
            return false;
        }
        $this->loader->loadRequirements(true);

        return true;
    }
}
