<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use App\Entity\InterestedParty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InterestedParty>
 */
class InterestedPartyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InterestedParty::class);
    }

    /**
     * Find parties with overdue communications
     */
    public function findOverdueCommunications(): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.nextCommunication < :now')
            ->setParameter('now', new DateTimeImmutable())
            ->orderBy('p.importance', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find critical/high importance parties
     */
    public function findHighImportance(): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.importance IN (:importance)')
            ->setParameter('importance', ['critical', 'high'])
            ->orderBy('p.importance', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find parties by type
     */
    public function findByType(string $type): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.partyType = :type')
            ->setParameter('type', $type)
            ->orderBy('p.importance', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get interested party statistics
     */
    public function getStatistics(): array
    {
        $total = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $highImportance = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.importance IN (:importance)')
            ->setParameter('importance', ['critical', 'high'])
            ->getQuery()
            ->getSingleScalarResult();

        $overdueCommunications = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.nextCommunication < :now')
            ->setParameter('now', new DateTimeImmutable())
            ->getQuery()
            ->getSingleScalarResult();

        $avgEngagement = $this->createQueryBuilder('p')
            ->select('AVG(p.satisfactionLevel)')
            ->where('p.satisfactionLevel IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'total' => $total,
            'high_importance' => $highImportance,
            'overdue_communications' => $overdueCommunications,
            'avg_satisfaction' => round((float) ($avgEngagement ?? 0), 2)
        ];
    }
}
