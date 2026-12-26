<?php

declare(strict_types=1);

namespace App\Repository\Authority;

use App\Entity\Authority\DoraRegisterOfInformation;
use App\Entity\Tenant;
use App\Service\Authority\DoraRoiReferenceDate;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository for DoraRegisterOfInformation.
 *
 * @extends ServiceEntityRepository<DoraRegisterOfInformation>
 */
class DoraRegisterOfInformationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DoraRegisterOfInformation::class);
    }

    /**
     * Returns the most recent RoI record for the given tenant, or null if none exists.
     */
    public function findLatestForTenant(Tenant $tenant): ?DoraRegisterOfInformation
    {
        return $this->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->orderBy('r.reportingDate', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Returns the RoI record for the stand that is due now (31 December of the previous year,
     * see {@see DoraRoiReferenceDate}), or null. The name is kept for its many callers.
     */
    public function findCurrentYearForTenant(Tenant $tenant): ?DoraRegisterOfInformation
    {
        $stand = DoraRoiReferenceDate::forExportDay(new DateTimeImmutable());

        return $this->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->andWhere('r.reportingDate >= :stand')
            ->andWhere('r.reportingDate < :next_day')
            ->setParameter('tenant', $tenant)
            ->setParameter('stand', $stand)
            ->setParameter('next_day', $stand->modify('+1 day'))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Returns all RoI records for the given tenant, ordered by reporting date desc.
     *
     * @return DoraRegisterOfInformation[]
     */
    public function findAllForTenant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->orderBy('r.reportingDate', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }
}
