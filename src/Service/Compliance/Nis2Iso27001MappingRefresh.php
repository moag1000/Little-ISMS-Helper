<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Command\SeedNis2Iso27001MappingsCommand;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Brings the seeded NIS2 ↔ ISO 27001 mappings of an instance in line with the code after a deploy (post-update step,
 * no command line): the migration removes seeded pairs that were wrong, this adds the corrected rows. Only where both
 * frameworks are loaded and the mappings were seeded before; an instance that never took them over gets none by itself.
 * Reviewed or hand-made pairs are never touched (only missing rows are added).
 */
final class Nis2Iso27001MappingRefresh
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SeedNis2Iso27001MappingsCommand $seeder,
    ) {
    }

    /** @return int rows added, -1 when not applicable */
    public function refresh(): int
    {
        $frameworks = $this->entityManager->getRepository(ComplianceFramework::class);
        $source = $frameworks->findOneBy(['code' => SeedNis2Iso27001MappingsCommand::SOURCE_FRAMEWORK]);
        $target = $frameworks->findOneBy(['code' => SeedNis2Iso27001MappingsCommand::TARGET_FRAMEWORK]);
        if (!$source instanceof ComplianceFramework || !$target instanceof ComplianceFramework) {
            return -1;
        }
        $seededBefore = $this->entityManager->getRepository(ComplianceMapping::class)
            ->count(['verifiedBy' => 'app:seed-nis2-iso27001-mappings']);
        if ($seededBefore === 0) {
            return -1;
        }

        return $this->seeder->seed($source, $target)['seeded'];
    }
}
