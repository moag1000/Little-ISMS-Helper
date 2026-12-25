<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use App\Entity\BCExercise;
use App\Entity\Tenant;
use App\Enum\BCExerciseStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BCExercise>
 */
class BCExerciseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BCExercise::class);
    }

    /**
     * Find upcoming exercises
     */
    public function findUpcoming(?Tenant $tenant): array
    {
        $qb = $this->createQueryBuilder('e')
            ->where('e.exerciseDate >= :now')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('now', new DateTimeImmutable())
            ->setParameter('statuses', [BCExerciseStatus::Planned->value, BCExerciseStatus::InProgress->value])
            ->orderBy('e.exerciseDate', \SortDirection::Ascending);

        // null = every tenant; only callers that resolved a SUPER_ADMIN
        // without tenant context may pass it.
        if ($tenant instanceof Tenant) {
            $qb->andWhere('e.tenant = :tenant')->setParameter('tenant', $tenant);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Find exercises with incomplete reports
     */
    public function findIncompleteReports(): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.status = :completed')
            ->andWhere('e.reportCompleted = :false')
            ->setParameter('completed', BCExerciseStatus::Completed->value)
            ->setParameter('false', false)
            ->orderBy('e.exerciseDate', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get exercise statistics
     */
    public function getStatistics(): array
    {
        $total = $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $completed = $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.status = :completed')
            ->setParameter('completed', BCExerciseStatus::Completed->value)
            ->getQuery()
            ->getSingleScalarResult();

        $planned = $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.status = :planned')
            ->setParameter('planned', BCExerciseStatus::Planned->value)
            ->getQuery()
            ->getSingleScalarResult();

        $avgSuccessRating = $this->createQueryBuilder('e')
            ->select('AVG(e.successRating)')
            ->where('e.status = :completed')
            ->andWhere('e.successRating IS NOT NULL')
            ->setParameter('completed', BCExerciseStatus::Completed->value)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'total' => $total,
            'completed' => $completed,
            'planned' => $planned,
            'avg_success_rating' => round((float) ($avgSuccessRating ?? 0), 2)
        ];
    }
}
