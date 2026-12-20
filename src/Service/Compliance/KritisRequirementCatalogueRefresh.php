<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Command\LoadKritisRequirementsCommand;
use App\Entity\ComplianceFramework;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Re-reads the KRITIS requirement catalogue after a deploy (post-update step, no command line), so
 * corrected legal references reach instances that loaded the framework earlier. Never loads the
 * framework itself: an organisation that did not activate KRITIS gets nothing. Requirement ids stay
 * the same, fulfilment data is not touched.
 */
final class KritisRequirementCatalogueRefresh
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoadKritisRequirementsCommand $loader,
    ) {
    }

    /** @return bool whether the catalogue was refreshed */
    public function refresh(): bool
    {
        $framework = $this->entityManager->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'KRITIS']);
        if (!$framework instanceof ComplianceFramework) {
            return false;
        }
        $this->loader->loadRequirements(true);

        return true;
    }
}
