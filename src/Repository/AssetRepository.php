<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tenant;
use App\Entity\Asset;
use App\Enum\AssetStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Asset Repository
 *
 * Repository for querying Asset entities with custom business logic queries.
 *
 * @extends ServiceEntityRepository<Asset>
 *
 * @method Asset|null find($id, $lockMode = null, $lockVersion = null)
 * @method Asset|null findOneBy(array $criteria, array $orderBy = null)
 * @method Asset[]    findAll()
 * @method Asset[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AssetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Asset::class);
    }

    /**
     * Find all active assets ordered by name.
     *
     * @return Asset[] Array of active Asset entities
     */
    public function findActiveAssets(Tenant $tenant): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->andWhere('a.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('status', AssetStatus::Active->value)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Count active assets grouped by asset type.
     *
     * @return array<array{assetType: string, count: int}> Array of counts per asset type
     */
    public function countByType(Tenant $tenant): array
    {
        return $this->createQueryBuilder('a')
            ->select('a.assetType, COUNT(a.id) as count')
            ->where('a.tenant = :tenant')
            ->andWhere('a.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('status', AssetStatus::Active->value)
            ->groupBy('a.assetType')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find all assets for a tenant (own assets only)
     *
     * @param Tenant $tenant The tenant to find assets for
     * @return Asset[] Array of Asset entities
     */
    public function findByTenant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * DORA — RoI scope filter.
     *
     * Returns only assets flagged as DORA-relevant (isDoraRelevant = true)
     * for the given tenant. Used by DoraRoiXbrlExporter::generate() to
     * restrict the XBRL export to Art. 28 ICT assets explicitly scoped
     * by the operator.
     *
     * @param Tenant $tenant The tenant to find assets for
     * @return Asset[] Array of DORA-scoped Asset entities
     */
    public function findByTenantAndDoraRelevant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->andWhere('a.isDoraRelevant = :dora')
            ->setParameter('tenant', $tenant)
            ->setParameter('dora', true)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find assets by tenant including all ancestors (for hierarchical governance)
     * This allows viewing inherited assets from parent companies, grandparents, etc.
     *
     * @param Tenant $tenant The tenant to find assets for
     * @param Tenant|null $parentTenant DEPRECATED: Use tenant's getAllAncestors() instead
     * @return Asset[] Array of Asset entities (own + inherited from all ancestors)
     */
    public function findByTenantIncludingParent(Tenant $tenant, ?Tenant $parentTenant = null): array
    {
        // Get all ancestors (parent, grandparent, great-grandparent, etc.)
        $ancestors = $tenant->getAllAncestors();

        $queryBuilder = $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->setParameter('tenant', $tenant);

        // Include assets from all ancestors in the hierarchy
        if ($ancestors !== []) {
            $queryBuilder->orWhere('a.tenant IN (:ancestors)')
               ->setParameter('ancestors', $ancestors);
        }

        return $queryBuilder
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get asset statistics for a specific tenant
     *
     * @param Tenant $tenant The tenant
     * @return array{total: int, active: int, inactive: int} Asset statistics
     */
    public function getAssetStatsByTenant(Tenant $tenant): array
    {
        $total = (int) ($this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getSingleScalarResult());

        $active = (int) ($this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.tenant = :tenant')
            ->andWhere('a.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('status', AssetStatus::Active->value)
            ->getQuery()
            ->getSingleScalarResult());

        return [
            'total' => (int) $total,
            'active' => (int) $active,
            'inactive' => (int) ($total - $active),
        ];
    }

    /**
     * Find active assets for a specific tenant
     *
     * @param Tenant $tenant The tenant
     * @return Asset[] Array of active asset entities
     */
    public function findActiveAssetsByTenant(Tenant $tenant): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->andWhere('a.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('status', AssetStatus::Active->value)
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find assets by tenant including all subsidiaries (for corporate parent view)
     * This allows viewing aggregated assets from all subsidiary companies
     *
     * @param Tenant $tenant The tenant to find assets for
     * @return Asset[] Array of Asset entities (own + from all subsidiaries)
     */
    public function findByTenantIncludingSubsidiaries(Tenant $tenant): array
    {
        // Get all subsidiaries recursively
        $subsidiaries = $tenant->getAllSubsidiaries();

        $queryBuilder = $this->createQueryBuilder('a')
            ->where('a.tenant = :tenant')
            ->setParameter('tenant', $tenant);

        // Include assets from all subsidiaries in the hierarchy
        if ($subsidiaries !== []) {
            $queryBuilder->orWhere('a.tenant IN (:subsidiaries)')
               ->setParameter('subsidiaries', $subsidiaries);
        }

        return $queryBuilder
            ->orderBy('a.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find tenant-less (orphaned) assets — tenant_id IS NULL.
     *
     * TenantFilter wird waehrend der Query deaktiviert; sonst kombiniert
     * Doctrine "tenant IS NULL" mit "tenant_id = :current" zu einer
     * widerspruechlichen Bedingung und liefert 0 Resultate. Caller-Side
     * Authorization noetig: Nur Admins/SuperAdmins sollen Orphans sehen.
     *
     * @return Asset[]
     */
    public function findOrphaned(): array
    {
        return $this->withoutTenantFilter(
            fn () => $this->createQueryBuilder('a')
                ->where('a.tenant IS NULL')
                ->orderBy('a.name', \SortDirection::Ascending)
                ->getQuery()
                ->getResult()
        );
    }

    /**
     * Find every asset in the system, regardless of tenant scope.
     *
     * Bypasses TenantFilter — for admin/super-admin tools that need a
     * cross-tenant overview (Data-Repair, Konzern-Reporting). Caller MUST
     * enforce role-based authorization.
     *
     * @return Asset[]
     */
    public function findAllAcrossTenants(): array
    {
        return $this->withoutTenantFilter(
            fn () => $this->createQueryBuilder('a')
                ->orderBy('a.name', \SortDirection::Ascending)
                ->getQuery()
                ->getResult()
        );
    }

    /**
     * Count assets for a tenant that are flagged as DORA-relevant.
     *
     * Returns 0 gracefully when the isDoraRelevant field is not yet present
     * (e.g. when the entity-level DORA flag migration has not yet run).
     * Once feat/dora-roi-scope-entity-flag is merged this returns a real count.
     */
    public function countByTenantAndDoraRelevant(Tenant $tenant): int
    {
        try {
            return (int) $this->createQueryBuilder('a')
                ->select('COUNT(a.id)')
                ->where('a.tenant = :tenant')
                ->andWhere('a.isDoraRelevant = true')
                ->setParameter('tenant', $tenant)
                ->getQuery()
                ->getSingleScalarResult();
        } catch (\Throwable) {
            // isDoraRelevant column not yet available — safe default
            return 0;
        }
    }

    /**
     * Run a callback with the Doctrine TenantFilter temporarily disabled.
     */
    private function withoutTenantFilter(callable $fn): mixed
    {
        $em = $this->getEntityManager();
        $filters = $em->getFilters();
        $wasEnabled = $filters->isEnabled('tenant_filter');
        if ($wasEnabled) {
            $filters->suspend('tenant_filter');
        }
        try {
            return $fn();
        } finally {
            if ($wasEnabled) {
                $filters->restore('tenant_filter');
            }
        }
    }
}
