<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SupplierCriticalityLevel;
use App\Entity\Tenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SupplierCriticalityLevel>
 */
class SupplierCriticalityLevelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupplierCriticalityLevel::class);
    }

    /**
     * Returns all active levels for a tenant, ordered by sortOrder ASC.
     *
     * @return SupplierCriticalityLevel[]
     */
    public function findActiveByTenant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('scl')
            ->where('scl.tenant = :tenant')
            ->andWhere('scl.isActive = true')
            ->setParameter('tenant', $tenant)
            ->orderBy('scl.sortOrder', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns all levels (active and inactive) for admin management.
     *
     * @return SupplierCriticalityLevel[]
     */
    public function findAllByTenant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('scl')
            ->where('scl.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->orderBy('scl.sortOrder', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find a specific level by code for a tenant.
     */
    public function findByTenantAndCode(Tenant $tenant, string $code): ?SupplierCriticalityLevel
    {
        return $this->findOneBy(['tenant' => $tenant, 'code' => $code]);
    }

    /**
     * Returns the default level for a tenant (first active default, or first active).
     */
    public function findDefaultForTenant(Tenant $tenant): ?SupplierCriticalityLevel
    {
        $default = $this->findOneBy(['tenant' => $tenant, 'isDefault' => true, 'isActive' => true]);
        if ($default !== null) {
            return $default;
        }
        // Fallback: first active level
        $levels = $this->findActiveByTenant($tenant);
        return $levels[0] ?? null;
    }

    /**
     * The standard levels a tenant lacks: the 4 canonical ones when it has none yet, else nothing.
     * Pure read; {@see \App\Service\Tenant\TenantDefaults} is the one writer (at creation, after an update).
     *
     * @return list<SupplierCriticalityLevel>
     */
    public function missingDefaultsFor(Tenant $tenant): array
    {
        if ($tenant->getId() === null || count($this->findBy(['tenant' => $tenant], ['id' => 'ASC'], 1)) > 0) {
            return [];
        }

        $defaults = [
            ['code' => 'critical', 'labelDe' => 'Kritisch', 'labelEn' => 'Critical', 'sortOrder' => 10, 'color' => 'danger', 'isDefault' => false],
            ['code' => 'high', 'labelDe' => 'Hoch', 'labelEn' => 'High', 'sortOrder' => 20, 'color' => 'warning', 'isDefault' => false],
            ['code' => 'medium', 'labelDe' => 'Mittel', 'labelEn' => 'Medium', 'sortOrder' => 30, 'color' => 'info', 'isDefault' => true],
            ['code' => 'low', 'labelDe' => 'Gering', 'labelEn' => 'Low', 'sortOrder' => 40, 'color' => 'secondary', 'isDefault' => false],
        ];

        $rows = [];
        foreach ($defaults as $data) {
            $rows[] = (new SupplierCriticalityLevel())
                ->setTenant($tenant)
                ->setCode($data['code'])
                ->setLabelDe($data['labelDe'])
                ->setLabelEn($data['labelEn'])
                ->setSortOrder($data['sortOrder'])
                ->setColor($data['color'])
                ->setIsDefault($data['isDefault'])
                ->setIsActive(true);
        }

        return $rows;
    }
}
