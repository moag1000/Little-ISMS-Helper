<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\Tenant;
use Doctrine\ORM\EntityRepository;

/**
 * An adapter's open records without loading the end states: the statuses that make `isCompleted()` true come
 * from one constant that both read, so the SQL filter is not a second definition of "done" (W12, load: a long-running
 * organisation's closed incidents and finished audits are not read on every My Day call).
 */
trait FindsOpenByStatus
{
    /**
     * @template T of object
     * @param EntityRepository<T> $repository
     * @param list<string> $completedStatuses stored status values of the end states
     * @return list<T>
     */
    private function findNotInStatus(EntityRepository $repository, Tenant $tenant, array $completedStatuses): array
    {
        return $repository->createQueryBuilder('e')
            ->andWhere('e.tenant = :tenant')
            ->andWhere('e.status NOT IN (:done)')
            ->setParameter('tenant', $tenant)
            ->setParameter('done', $completedStatuses)
            ->getQuery()
            ->getResult();
    }
}
