<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditChecklist;
use App\Entity\InternalAudit;
use App\Entity\ComplianceFramework;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Audit Checklist Repository
 *
 * Repository for querying AuditChecklist entities with comprehensive audit statistics and verification tracking.
 *
 * @extends ServiceEntityRepository<AuditChecklist>
 *
 * @method AuditChecklist|null find($id, $lockMode = null, $lockVersion = null)
 * @method AuditChecklist|null findOneBy(array $criteria, array $orderBy = null)
 * @method AuditChecklist[]    findAll()
 * @method AuditChecklist[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AuditChecklistRepository extends ServiceEntityRepository
{
    /** Audits whose verdicts feed fulfilment: the report is out (rework after rejection does not count). */
    public const array REPORTED_AUDIT_STATUSES = ['reported', 'approved', 'closed', 'completed'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditChecklist::class);
    }

    /**
     * Find all checklist items for a specific internal audit.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return AuditChecklist[] Array of checklist items sorted by creation date
     */
    public function findByAudit(InternalAudit $internalAudit): array
    {
        return $this->createQueryBuilder('ac')
            ->where('ac.audit = :audit')
            ->setParameter('audit', $internalAudit)
            ->orderBy('ac.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find checklist items for a specific framework within an audit.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @param ComplianceFramework $complianceFramework Compliance framework to filter by
     * @return AuditChecklist[] Array of checklist items sorted by requirement ID
     */
    public function findByAuditAndFramework(InternalAudit $internalAudit, ComplianceFramework $complianceFramework): array
    {
        return $this->createQueryBuilder('ac')
            ->join('ac.requirement', 'r')
            ->where('ac.audit = :audit')
            ->andWhere('r.framework = :framework')
            ->setParameter('audit', $internalAudit)
            ->setParameter('framework', $complianceFramework)
            ->orderBy('r.requirementId', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get comprehensive audit statistics for dashboard and reporting.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return array<string, int|float> Statistics array containing:
     *   - total: Total checklist items
     *   - compliant: Count of compliant items
     *   - partial: Count of partially compliant items
     *   - non_compliant: Count of non-compliant items
     *   - not_checked: Count of items not yet verified
     *   - verified: Count of items with verification date
     *   - with_findings: Count of items with documented findings
     *   - average_score: Average compliance score (0-100)
     */
    public function getAuditStatistics(InternalAudit $internalAudit): array
    {
        $queryBuilder = $this->createQueryBuilder('ac');

        $total = (int) ($queryBuilder->select('COUNT(ac.id)')
            ->where('ac.audit = :audit')
            ->setParameter('audit', $internalAudit)
            ->getQuery()
            ->getSingleScalarResult());

        return [
            'total' => $total,

            'compliant' => (int) ($this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verificationStatus = :status')
                ->setParameter('audit', $internalAudit)
                ->setParameter('status', 'compliant')
                ->getQuery()
                ->getSingleScalarResult()),

            'partial' => (int) ($this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verificationStatus = :status')
                ->setParameter('audit', $internalAudit)
                ->setParameter('status', 'partial')
                ->getQuery()
                ->getSingleScalarResult()),

            'non_compliant' => (int) ($this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verificationStatus = :status')
                ->setParameter('audit', $internalAudit)
                ->setParameter('status', 'non_compliant')
                ->getQuery()
                ->getSingleScalarResult()),

            'not_checked' => (int) ($this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verificationStatus = :status')
                ->setParameter('audit', $internalAudit)
                ->setParameter('status', 'not_checked')
                ->getQuery()
                ->getSingleScalarResult()),

            'verified' => (int) $this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verifiedAt IS NOT NULL')
                ->setParameter('audit', $internalAudit)
                ->getQuery()
                ->getSingleScalarResult(),

            'with_findings' => (int) $this->createQueryBuilder('ac')
                ->select('COUNT(ac.id)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.findings IS NOT NULL')
                ->andWhere('ac.findings != :empty')
                ->setParameter('audit', $internalAudit)
                ->setParameter('empty', '')
                ->getQuery()
                ->getSingleScalarResult(),

            'average_score' => (float) ($this->createQueryBuilder('ac')
                ->select('AVG(ac.complianceScore)')
                ->where('ac.audit = :audit')
                ->andWhere('ac.verificationStatus != :na')
                ->setParameter('audit', $internalAudit)
                ->setParameter('na', 'not_applicable')
                ->getQuery()
                ->getSingleScalarResult() ?? 0),
        ];
    }

    /**
     * Find checklist items with non-compliances for corrective action planning.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return AuditChecklist[] Array of non-compliant items sorted by score (worst first)
     */
    public function findNonCompliances(InternalAudit $internalAudit): array
    {
        return $this->createQueryBuilder('ac')
            ->where('ac.audit = :audit')
            ->andWhere('ac.verificationStatus IN (:statuses)')
            ->setParameter('audit', $internalAudit)
            ->setParameter('statuses', ['non_compliant', 'partial'])
            ->orderBy('ac.complianceScore', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find checklist items not yet verified for audit progress tracking.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return AuditChecklist[] Array of unchecked items
     */
    public function findNotChecked(InternalAudit $internalAudit): array
    {
        return $this->createQueryBuilder('ac')
            ->where('ac.audit = :audit')
            ->andWhere('ac.verificationStatus = :status')
            ->setParameter('audit', $internalAudit)
            ->setParameter('status', 'not_checked')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get checklist items organized by compliance framework for structured reporting.
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return array<string, AuditChecklist[]> Associative array with framework names as keys
     */
    public function getGroupedByFramework(InternalAudit $internalAudit): array
    {
        $items = $this->createQueryBuilder('ac')
            ->join('ac.requirement', 'r')
            ->join('r.framework', 'f')
            ->where('ac.audit = :audit')
            ->setParameter('audit', $internalAudit)
            ->orderBy('f.name', \SortDirection::Ascending)
            ->addOrderBy('r.requirementId', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $grouped = [];
        foreach ($items as $item) {
            $frameworkName = $item->getRequirement()->getFramework()->getName();
            if (!isset($grouped[$frameworkName])) {
                $grouped[$frameworkName] = [];
            }
            $grouped[$frameworkName][] = $item;
        }

        return $grouped;
    }

    /**
     * Find checklist items for detailed requirements only (excluding high-level categories).
     *
     * @param InternalAudit $internalAudit Internal audit entity
     * @return AuditChecklist[] Array of detailed requirement items sorted by requirement ID
     */
    public function findDetailedRequirements(InternalAudit $internalAudit): array
    {
        return $this->createQueryBuilder('ac')
            ->join('ac.requirement', 'r')
            ->where('ac.audit = :audit')
            ->andWhere('r.requirementType IN (:types)')
            ->setParameter('audit', $internalAudit)
            ->setParameter('types', ['detailed', 'sub_requirement'])
            ->orderBy('r.requirementId', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * The organisation's audit verdicts since a date, newest first (fulfilment
     * rule for audit results). Unverified items and "not applicable" are left out.
     *
     * @return list<AuditChecklist>
     */
    public function findVerdictsSince(\App\Entity\Tenant $tenant, \DateTimeInterface $since): array
    {
        return $this->createQueryBuilder('ac')
            ->innerJoin('ac.audit', 'a')
            ->where('ac.tenant = :tenant')
            ->andWhere('ac.verifiedAt >= :since')
            ->andWhere('ac.verificationStatus IN (:verdicts)')
            // S20: a verdict counts once the audit is reported — not while anybody could still change it
            ->andWhere('a.status IN (:reported)')
            ->setParameter('tenant', $tenant)
            ->setParameter('since', $since)
            ->setParameter('verdicts', ['compliant', 'partial', 'non_compliant'])
            ->setParameter('reported', self::REPORTED_AUDIT_STATUSES)
            ->orderBy('ac.verifiedAt', \SortDirection::Descending)
            ->addOrderBy('ac.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }
}
