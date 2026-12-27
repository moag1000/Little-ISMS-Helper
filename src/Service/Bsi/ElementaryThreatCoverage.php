<?php

declare(strict_types=1);

namespace App\Service\Bsi;

use App\Entity\Asset;
use App\Entity\ElementaryThreat;
use App\Entity\Risk;
use Doctrine\ORM\EntityManagerInterface;

/**
 * BSI 200-3: which elementary threats (G 0.1 to G 0.47) are assessed for a target object and which are still
 * open. A threat counts as assessed when a risk of the asset names it; the app does not decide that a threat
 * is irrelevant for an object, so every threat without a risk stays "not assessed".
 */
final class ElementaryThreatCoverage
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return array{rows: list<array{threat: ElementaryThreat, risks: list<Risk>}>, assessed: int, total: int}
     */
    public function forAsset(Asset $asset): array
    {
        /** @var list<ElementaryThreat> $threats */
        $threats = $this->entityManager->getRepository(ElementaryThreat::class)->findBy([], ['id' => 'ASC']);

        $byThreat = [];
        foreach ($asset->getRisks() as $risk) {
            $threat = $risk->getElementaryThreat();
            if ($threat instanceof ElementaryThreat) {
                $byThreat[(int) $threat->getId()][] = $risk;
            }
        }

        $rows = [];
        $assessed = 0;
        foreach ($threats as $threat) {
            $risks = $byThreat[(int) $threat->getId()] ?? [];
            if ($risks !== []) {
                ++$assessed;
            }
            $rows[] = ['threat' => $threat, 'risks' => $risks];
        }

        return ['rows' => $rows, 'assessed' => $assessed, 'total' => count($threats)];
    }

    public function totalThreats(): int
    {
        return $this->entityManager->getRepository(ElementaryThreat::class)->count([]);
    }

    /**
     * Number of assessed threats per asset id (one query, only assets that have at least one).
     *
     * @param array<Asset> $assets
     * @return array<int, int>
     */
    public function assessedCounts(array $assets): array
    {
        if ($assets === []) {
            return [];
        }
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(r.asset) AS assetId', 'COUNT(DISTINCT IDENTITY(r.elementaryThreat)) AS assessed')
            ->from(Risk::class, 'r')
            ->where('r.asset IN (:assets)')
            ->andWhere('r.elementaryThreat IS NOT NULL')
            ->groupBy('r.asset')
            ->setParameter('assets', $assets)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['assetId']] = (int) $row['assessed'];
        }

        return $counts;
    }
}
