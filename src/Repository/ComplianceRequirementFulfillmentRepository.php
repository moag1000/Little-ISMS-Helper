<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Tenant;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceFramework;
use App\Enum\ComplianceRequirementFulfillmentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ComplianceRequirementFulfillment>
 *
 * @method ComplianceRequirementFulfillment|null find($id, $lockMode = null, $lockVersion = null)
 * @method ComplianceRequirementFulfillment|null findOneBy(array $criteria, array $orderBy = null)
 * @method ComplianceRequirementFulfillment[]    findAll()
 * @method ComplianceRequirementFulfillment[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ComplianceRequirementFulfillmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ComplianceRequirementFulfillment::class);
    }

    /**
     * Find or create fulfillment record for tenant and requirement
     */
    public function findOrCreateForTenantAndRequirement(
        Tenant $tenant,
        ComplianceRequirement $complianceRequirement
    ): ComplianceRequirementFulfillment {
        $fulfillment = $this->findOneBy([
            'tenant' => $tenant,
            'requirement' => $complianceRequirement,
        ]);

        if (!$fulfillment) {
            $fulfillment = new ComplianceRequirementFulfillment();
            $fulfillment->setTenant($tenant);
            $fulfillment->setRequirement($complianceRequirement);
        }

        return $fulfillment;
    }

    /**
     * Get all fulfillments for a tenant (own only, no inheritance)
     *
     * @return ComplianceRequirementFulfillment[]
     */
    public function findByTenant(Tenant $tenant): array
    {
        return $this->findBy(['tenant' => $tenant]);
    }

    /**
     * Get all fulfillments for a tenant including inherited from parent
     * Used for corporate hierarchies with hierarchical governance model
     *
     * @param Tenant $tenant Current tenant
     * @param Tenant|null $parent Parent tenant (optional)
     * @return ComplianceRequirementFulfillment[]
     */
    public function findByTenantIncludingParent(Tenant $tenant, ?Tenant $parent = null): array
    {
        if (!$parent instanceof Tenant) {
            return $this->findByTenant($tenant);
        }

        return $this->createQueryBuilder('f')
            ->where('f.tenant = :tenant OR f.tenant = :parent')
            ->setParameter('tenant', $tenant)
            ->setParameter('parent', $parent)
            ->orderBy('f.tenant', \SortDirection::Descending) // Own fulfillments first
            ->addOrderBy('f.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get all fulfillments for a framework and tenant
     *
     * @return ComplianceRequirementFulfillment[]
     */
    public function findByFrameworkAndTenant(ComplianceFramework $complianceFramework, Tenant $tenant): array
    {
        return $this->createQueryBuilder('f')
            ->join('f.requirement', 'r')
            ->addSelect('r')
            ->where('r.framework = :framework')
            ->andWhere('f.tenant = :tenant')
            ->setParameter('framework', $complianceFramework)
            ->setParameter('tenant', $tenant)
            ->orderBy('r.requirementId', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Calculate average fulfillment percentage for a framework and tenant
     *
     * @return float Average percentage (0-100)
     */
    public function getAverageFulfillmentPercentage(ComplianceFramework $complianceFramework, Tenant $tenant): float
    {
        $result = $this->createQueryBuilder('f')
            ->select('AVG(CASE WHEN f.applicable = true THEN f.fulfillmentPercentage ELSE 100 END) as avg_percentage')
            ->join('f.requirement', 'r')
            ->where('r.framework = :framework')
            ->andWhere('f.tenant = :tenant')
            ->setParameter('framework', $complianceFramework)
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getSingleScalarResult();

        return round((float) $result, 2);
    }

    /**
     * Get fulfillments that are overdue for review
     *
     * @return ComplianceRequirementFulfillment[]
     */
    public function findOverdueForReview(Tenant $tenant): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.tenant = :tenant')
            ->andWhere('f.nextReviewDate < :now')
            ->setParameter('tenant', $tenant)
            ->setParameter('now', new DateTimeImmutable())
            ->orderBy('f.nextReviewDate', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get fulfillments by status
     *
     * @return ComplianceRequirementFulfillment[]
     */
    public function findByStatus(Tenant $tenant, string $status): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.tenant = :tenant')
            ->andWhere('f.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('status', $status)
            ->getQuery()
            ->getResult();
    }

    /**
     * Return the tenant-scoped fulfillment percentage (0–100) for a single
     * ComplianceRequirement. Returns 0 when no fulfillment record exists for
     * this tenant/requirement pair.
     *
     * Used by IsoToBsiGapService::classify() to determine whether an ISO
     * control has actually been worked on before claiming BSI coverage.
     */
    public function percentageFor(Tenant $tenant, ComplianceRequirement $requirement): int
    {
        /** @var ComplianceRequirementFulfillment|null $fulfillment */
        $fulfillment = $this->findOneBy([
            'tenant'      => $tenant,
            'requirement' => $requirement,
        ]);

        if ($fulfillment === null) {
            return 0;
        }

        return $fulfillment->getFulfillmentPercentage();
    }

    /**
     * Gap-export status vocabulary derived from a fulfilment percentage.
     */
    public static function exportStatusFor(int $percentage): string
    {
        return match (true) {
            $percentage >= 100 => 'implemented',
            $percentage > 0 => 'partially_implemented',
            default => 'not_implemented',
        };
    }

    /**
     * Share of a framework's top-level requirements (core/detailed, no parent)
     * the organisation has fulfilled to 100 %, per framework — the one
     * tenant-aware "Erfüllung" figure of framework lists and hints.
     *
     * @param array<int> $frameworkIds
     * @return array<int, float> framework id → percentage (one decimal)
     */
    public function fulfilledShareByFramework(Tenant $tenant, array $frameworkIds): array
    {
        $result = array_fill_keys($frameworkIds, 0.0);
        if ($frameworkIds === []) {
            return $result;
        }
        $em = $this->getEntityManager();

        /** @var list<array{fw: int|string, n: int|string}> $totals */
        $totals = $em->createQueryBuilder()
            ->select('IDENTITY(r.framework) AS fw', 'COUNT(r.id) AS n')
            ->from(ComplianceRequirement::class, 'r')
            ->where('r.framework IN (:fw)')
            ->andWhere('r.parentRequirement IS NULL')
            ->andWhere("r.requirementType IN ('core', 'detailed')")
            ->setParameter('fw', $frameworkIds)
            ->groupBy('r.framework')
            ->getQuery()
            ->getArrayResult();

        /** @var list<array{fw: int|string, n: int|string}> $fulfilled */
        $fulfilled = $this->createQueryBuilder('f')
            ->select('IDENTITY(r.framework) AS fw', 'COUNT(f.id) AS n')
            ->join('f.requirement', 'r')
            ->where('f.tenant = :tenant')
            ->andWhere('r.framework IN (:fw)')
            ->andWhere('r.parentRequirement IS NULL')
            ->andWhere("r.requirementType IN ('core', 'detailed')")
            ->andWhere('f.applicable = true')
            ->andWhere('f.fulfillmentPercentage >= 100')
            ->setParameter('tenant', $tenant)
            ->setParameter('fw', $frameworkIds)
            ->groupBy('r.framework')
            ->getQuery()
            ->getArrayResult();

        $done = [];
        foreach ($fulfilled as $row) {
            $done[(int) $row['fw']] = (int) $row['n'];
        }
        foreach ($totals as $row) {
            $total = (int) $row['n'];
            $id = (int) $row['fw'];
            $result[$id] = $total > 0 ? round(($done[$id] ?? 0) / $total * 100, 1) : 0.0;
        }

        return $result;
    }

    /**
     * Batch variant of percentageFor(): one query for many requirements.
     * Requirements without a fulfillment row for the tenant map to 0.
     *
     * @param iterable<ComplianceRequirement> $requirements
     * @return array<int, int> requirement id => percentage (0-100)
     */
    public function percentagesFor(Tenant $tenant, iterable $requirements): array
    {
        $ids = [];
        foreach ($requirements as $requirement) {
            $id = $requirement->getId();
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }
        $result = array_fill_keys(array_keys($ids), 0);
        if ($ids === []) {
            return $result;
        }

        /** @var list<array{rid: int|string, pct: int|string|null}> $rows */
        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.requirement) AS rid', 'f.fulfillmentPercentage AS pct')
            ->where('f.tenant = :tenant')
            ->andWhere('f.requirement IN (:ids)')
            ->setParameter('tenant', $tenant)
            ->setParameter('ids', array_values($ids))
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $result[(int) $row['rid']] = (int) ($row['pct'] ?? 0);
        }

        return $result;
    }

    /**
     * Return the titles of evidence documents linked to the ComplianceRequirement
     * that belong to the given tenant.
     *
     * The `compliance_requirement_evidence` M2M join table has NO tenant column and
     * `ComplianceRequirement` is framework-level shared data, so iterating
     * `$requirement->getEvidenceDocuments()` would return documents owned by ANY
     * tenant — a cross-tenant evidence leak.
     *
     * Fix: use a DQL query that joins through the M2M relation to `Document` and
     * filters `WHERE doc.tenant = :tenant`. Only documents whose `tenant` column
     * matches the requesting tenant are returned.
     *
     * @return list<string> Document original-filenames (human-readable titles); [] if none
     */
    public function evidenceTitlesFor(Tenant $tenant, ComplianceRequirement $requirement): array
    {
        /** @var list<array{originalFilename: string|null}> $rows */
        $rows = $this->getEntityManager()
            ->createQuery(
                'SELECT doc.originalFilename
                 FROM App\Entity\ComplianceRequirement r
                 JOIN r.evidenceDocuments doc
                 WHERE r = :requirement
                   AND doc.tenant = :tenant'
            )
            ->setParameter('requirement', $requirement)
            ->setParameter('tenant', $tenant)
            ->getScalarResult();

        $titles = [];
        foreach ($rows as $row) {
            $name = $row['originalFilename'] ?? null;
            if ($name !== null && $name !== '') {
                $titles[] = $name;
            }
        }

        return $titles;
    }

    /**
     * Return both the fulfillment percentage and the (tenant-scoped) evidence
     * titles for a single requirement in ONE database round-trip.
     *
     * Avoids the N+1 pattern that arises when classify() calls percentageFor()
     * and evidenceTitlesFor() separately for every fulfilled ISO requirement.
     *
     * When no fulfillment record exists for this tenant/requirement pair the
     * method returns `['pct' => 0, 'evidence' => []]` so callers can treat
     * an absent record identically to an unfulfilled one.
     *
     * @return array{pct: int, evidence: list<string>}
     */
    public function fulfillmentDataFor(Tenant $tenant, ComplianceRequirement $requirement): array
    {
        /** @var ComplianceRequirementFulfillment|null $fulfillment */
        $fulfillment = $this->findOneBy([
            'tenant'      => $tenant,
            'requirement' => $requirement,
        ]);

        if ($fulfillment === null) {
            return ['pct' => 0, 'evidence' => []];
        }

        return [
            'pct'      => $fulfillment->getFulfillmentPercentage(),
            'evidence' => $this->evidenceTitlesFor($tenant, $requirement),
        ];
    }

    /**
     * Get compliance statistics for a tenant
     *
     * @return array{total: int, applicable: int, not_applicable: int, fully_implemented: int, in_progress: int, not_started: int, avg_fulfillment: float}
     */
    public function getComplianceStats(Tenant $tenant): array
    {
        $queryBuilder = $this->createQueryBuilder('f');

        $result = $queryBuilder
            ->select([
                'COUNT(f.id) as total',
                'SUM(CASE WHEN f.applicable = true THEN 1 ELSE 0 END) as applicable',
                'SUM(CASE WHEN f.applicable = false THEN 1 ELSE 0 END) as not_applicable',
                'SUM(CASE WHEN f.applicable = true AND f.fulfillmentPercentage = 100 THEN 1 ELSE 0 END) as fully_implemented',
                'SUM(CASE WHEN f.status = :in_progress THEN 1 ELSE 0 END) as in_progress',
                'SUM(CASE WHEN f.status = :not_started THEN 1 ELSE 0 END) as not_started',
                'AVG(CASE WHEN f.applicable = true THEN f.fulfillmentPercentage ELSE 100 END) as avg_fulfillment',
            ])
            ->where('f.tenant = :tenant')
            ->setParameter('tenant', $tenant)
            ->setParameter('in_progress', ComplianceRequirementFulfillmentStatus::InProgress->value)
            ->setParameter('not_started', ComplianceRequirementFulfillmentStatus::NotStarted->value)
            ->getQuery()
            ->getSingleResult();

        return [
            'total' => (int) $result['total'],
            'applicable' => (int) $result['applicable'],
            'not_applicable' => (int) $result['not_applicable'],
            'fully_implemented' => (int) $result['fully_implemented'],
            'in_progress' => (int) $result['in_progress'],
            'not_started' => (int) $result['not_started'],
            'avg_fulfillment' => round((float) $result['avg_fulfillment'], 2),
        ];
    }

    /**
     * Fulfilments of one organisation whose value a person set next to a rule
     * (override), optionally by source and only those due for review.
     *
     * @return list<ComplianceRequirementFulfillment>
     */
    public function findOverrides(Tenant $tenant, ?string $source = null, bool $dueOnly = false): array
    {
        $qb = $this->createQueryBuilder('f')
            ->addSelect('r', 'fw')
            ->join('f.requirement', 'r')
            ->join('r.framework', 'fw')
            ->where('f.tenant = :tenant')
            ->andWhere('f.overrideSource IS NOT NULL')
            ->setParameter('tenant', $tenant)
            ->orderBy('f.overrideReviewDue', \SortDirection::Ascending)
            ->addOrderBy('fw.code', \SortDirection::Ascending)
            ->addOrderBy('r.requirementId', \SortDirection::Ascending);
        if ($source !== null) {
            $qb->andWhere('f.overrideSource = :source')->setParameter('source', $source);
        }
        if ($dueOnly) {
            $qb->andWhere('f.overrideReviewDue <= :today')->setParameter('today', new \DateTimeImmutable('today'));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Overrides whose review date has come, across organisations (planner source).
     *
     * @return list<ComplianceRequirementFulfillment>
     */
    public function findOverridesDueForReview(Tenant $tenant, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.tenant = :tenant')
            ->andWhere('f.overrideSource IS NOT NULL')
            ->andWhere('f.overrideReviewDue IS NOT NULL')
            ->andWhere('f.overrideReviewDue <= :until')
            ->setParameter('tenant', $tenant)
            ->setParameter('until', $until)
            ->getQuery()
            ->getResult();
    }

    /**
     * Fulfilment percentage per requirement id for the tenant, over the requirements of all given frameworks.
     *
     * @param array<ComplianceFramework> $frameworks
     * @return array<int, int|float>
     */
    public function percentagesByRequirement(array $frameworks, Tenant $tenant): array
    {
        if ($frameworks === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.requirement) AS req', 'f.fulfillmentPercentage AS pct')
            ->join('f.requirement', 'r')
            ->where('r.framework IN (:frameworks)')
            ->andWhere('f.tenant = :tenant')
            ->setParameter('frameworks', $frameworks)
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['req']] = $row['pct'];
        }

        return $map;
    }

    /**
     * Fulfilments the tool computes (rule engine wrote a derivation kind), without a hand
     * override and without a confirmed/overridden inheritance log: those count as inherited.
     * Reads the stored derivation kind, never re-derives.
     *
     * @return array<int, int> framework id => count
     */
    public function countDerivedByFramework(Tenant $tenant): array
    {
        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(r.framework) AS fw, COUNT(f.id) AS cnt')
            ->innerJoin('f.requirement', 'r')
            ->where('f.tenant = :tenant')
            ->andWhere('f.derivationKind IS NOT NULL')
            ->andWhere('f.overrideSource IS NULL')
            ->andWhere('NOT EXISTS (SELECT l.id FROM App\Entity\FulfillmentInheritanceLog l '
                . 'WHERE l.fulfillment = f AND l.reviewStatus IN (:inherited))')
            ->groupBy('r.framework')
            ->setParameter('tenant', $tenant)
            ->setParameter('inherited', [
                \App\Entity\FulfillmentInheritanceLog::STATUS_CONFIRMED,
                \App\Entity\FulfillmentInheritanceLog::STATUS_OVERRIDDEN,
            ])
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['fw']] = (int) $row['cnt'];
        }

        return $counts;
    }
}
