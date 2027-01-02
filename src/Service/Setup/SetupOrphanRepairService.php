<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Repository\IncidentRepository;
use App\Repository\RiskRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Setup wizard step 3: after a backup restore, find records without an organisation
 * (assets, risks, incidents) and assign them to one the user picks.
 *
 * {@see self::inspect()} only reads; {@see self::assignToTenant()} is the one write path.
 */
final class SetupOrphanRepairService
{
    public function __construct(
        private readonly AssetRepository $assetRepository,
        private readonly RiskRepository $riskRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{assets: int, risks: int, incidents: int, total: int, risks_without_assets: int}
     */
    public function inspect(): array
    {
        $assets = $this->countWithoutTenant($this->assetRepository->createQueryBuilder('a'), 'a');
        $risks = $this->countWithoutTenant($this->riskRepository->createQueryBuilder('r'), 'r');
        $incidents = $this->countWithoutTenant($this->incidentRepository->createQueryBuilder('i'), 'i');

        return [
            'assets' => $assets,
            'risks' => $risks,
            'incidents' => $incidents,
            'total' => $assets + $risks + $incidents,
            'risks_without_assets' => (int) $this->riskRepository->createQueryBuilder('r')
                ->select('COUNT(r.id)')->where('r.asset IS NULL')->getQuery()->getSingleScalarResult(),
        ];
    }

    /**
     * @return array{assets: int, risks: int, incidents: int} number of records assigned
     */
    public function assignToTenant(Tenant $tenant): array
    {
        $assets = $this->assetRepository->createQueryBuilder('a')->where('a.tenant IS NULL')->getQuery()->getResult();
        foreach ($assets as $asset) {
            $asset->setTenant($tenant);
        }

        $risks = $this->riskRepository->createQueryBuilder('r')->where('r.tenant IS NULL')->getQuery()->getResult();
        foreach ($risks as $risk) {
            $risk->setTenant($tenant);
        }

        $incidents = $this->incidentRepository->createQueryBuilder('i')->where('i.tenant IS NULL')->getQuery()->getResult();
        foreach ($incidents as $incident) {
            $incident->setTenant($tenant);
        }

        $this->entityManager->flush();

        return ['assets' => count($assets), 'risks' => count($risks), 'incidents' => count($incidents)];
    }

    private function countWithoutTenant(\Doctrine\ORM\QueryBuilder $qb, string $alias): int
    {
        return (int) $qb->select(sprintf('COUNT(%s.id)', $alias))
            ->where(sprintf('%s.tenant IS NULL', $alias))
            ->getQuery()
            ->getSingleScalarResult();
    }
}
