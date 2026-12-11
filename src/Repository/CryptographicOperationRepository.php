<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeInterface;
use App\Entity\CryptographicOperation;
use App\Enum\CryptographicOperationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CryptographicOperation>
 */
class CryptographicOperationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CryptographicOperation::class);
    }

    /**
     * Find operations by type
     */
    public function findByType(string $type): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.operationType = :type')
            ->setParameter('type', $type)
            ->orderBy('c.timestamp', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find failed operations
     */
    public function findFailedOperations(): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.status = :status')
            ->setParameter('status', CryptographicOperationStatus::Failure->value)
            ->orderBy('c.timestamp', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get operations within date range
     */
    public function findByDateRange(DateTimeInterface $start, DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.timestamp >= :start')
            ->andWhere('c.timestamp <= :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('c.timestamp', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get statistics for cryptographic operations
     */
    public function getStatistics(?DateTimeInterface $startDate = null, ?DateTimeInterface $endDate = null): array
    {
        $queryBuilder = $this->createQueryBuilder('c');

        if ($startDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        return [
            'total' => (int) $queryBuilder->select('COUNT(c.id)')->getQuery()->getSingleScalarResult(),
            'by_type' => $this->getCountByType($startDate, $endDate),
            'by_status' => $this->getCountByStatus($startDate, $endDate),
            'recent_failures' => count($this->findFailedOperations()),
        ];
    }

    private function getCountByType(?DateTimeInterface $startDate = null, ?DateTimeInterface $endDate = null): array
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->select('c.operationType as type, COUNT(c.id) as count')
            ->groupBy('c.operationType');

        if ($startDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        $results = $queryBuilder->getQuery()->getResult();

        $counts = [];
        foreach ($results as $result) {
            $counts[$result['type']] = (int) $result['count'];
        }

        return $counts;
    }

    private function getCountByStatus(?DateTimeInterface $startDate = null, ?DateTimeInterface $endDate = null): array
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->select('c.status, COUNT(c.id) as count')
            ->groupBy('c.status');

        if ($startDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate instanceof DateTimeInterface) {
            $queryBuilder->andWhere('c.timestamp <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        $results = $queryBuilder->getQuery()->getResult();

        $counts = [];
        foreach ($results as $result) {
            $counts[$result['status']] = (int) $result['count'];
        }

        return $counts;
    }
}
