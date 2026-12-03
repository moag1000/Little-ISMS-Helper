<?php

declare(strict_types=1);

namespace App\Service\ComplianceWizard;

use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Service\Perf\RequestMemo;

/**
 * Catalogue coverage of a framework for the wizard result (extracted from CoverageCheckService).
 */
final class CatalogueCoverage
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly ComplianceRequirementFulfillmentRepository $fulfillmentRepository,
        private readonly RequestMemo $memo,
        private readonly ?ComplianceRequirementRepository $requirementRepository = null,
    ) {
    }

    /**
     * Catalogue coverage: how many ComplianceRequirements of the framework
     * are fulfilled by the tenant (via ComplianceRequirementFulfillment).
     *
     * @return array{total: int, covered: int, percent: float}
     */
    public function of(string $frameworkCode, ?Tenant $tenant): array
    {
        if ($this->requirementRepository === null) {
            return ['total' => 0, 'covered' => 0, 'percent' => 0.0];
        }
        // All frameworks once (a few dozen rows): the page asks for one per wizard.
        /** @var array<string, \App\Entity\ComplianceFramework> $frameworksByCode */
        $frameworksByCode = $this->memo->remember('memo:wizard:frameworks_by_code', function (): array {
            $byCode = [];
            foreach ($this->frameworkRepository->findAll() as $candidate) {
                $byCode[(string) $candidate->getCode()] ??= $candidate;
            }

            return $byCode;
        });
        $framework = $frameworksByCode[$frameworkCode] ?? null;
        if ($framework === null) {
            return ['total' => 0, 'covered' => 0, 'percent' => 0.0];
        }
        // Denominator = the in-scope catalogue. For a BYO/tenant-uploaded
        // framework (e.g. TISAX, where the assessor uploaded their own VDA-ISA
        // workbook) the in-scope controls are the tenant's OWN uploaded rows —
        // NOT the full library skeleton. Counting the skeleton (134) instead of
        // the uploaded scope (~80) understates coverage and shows the client
        // controls they never assessed. For shared-catalogue frameworks
        // (ISO/NIS2/…) there is no per-tenant upload, so the catalogue is all
        // requirements. In both cases exclude non-catalogue rows ('section'
        // headers, 'legacy_unmapped' parked ad-hoc ids).
        $notJunk = "(r.category IS NULL OR r.category NOT IN ('section', 'legacy_unmapped'))";

        $uploadedTotal = $tenant === null ? 0 : (int) $this->requirementRepository->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.framework = :fw')
            ->andWhere('r.uploadTenant = :tenant')
            ->andWhere($notJunk)
            ->setParameter('fw', $framework)
            ->setParameter('tenant', $tenant)
            ->getQuery()->getSingleScalarResult();

        if ($uploadedTotal > 0) {
            $total = $uploadedTotal;
            $coveredQb = $this->fulfillmentRepository->createQueryBuilder('f')
                ->select('COUNT(f.id)')->join('f.requirement', 'r')
                ->where('r.framework = :fw')->andWhere('r.uploadTenant = :tenant')
                ->andWhere('f.tenant = :tenant')->andWhere('f.status IN (:status)')->andWhere($notJunk)
                ->setParameter('fw', $framework)->setParameter('tenant', $tenant)
                ->setParameter('status', ['implemented', 'verified']);
        } else {
            $total = (int) $this->requirementRepository->createQueryBuilder('r')
                ->select('COUNT(r.id)')->where('r.framework = :fw')->andWhere($notJunk)
                ->setParameter('fw', $framework)->getQuery()->getSingleScalarResult();
            if ($total === 0 || $tenant === null) {
                return ['total' => $total, 'covered' => 0, 'percent' => 0.0];
            }
            $coveredQb = $this->fulfillmentRepository->createQueryBuilder('f')
                ->select('COUNT(f.id)')->join('f.requirement', 'r')
                ->where('r.framework = :fw')->andWhere('f.tenant = :tenant')
                ->andWhere('f.status IN (:status)')->andWhere($notJunk)
                ->setParameter('fw', $framework)->setParameter('tenant', $tenant)
                ->setParameter('status', ['implemented', 'verified']);
        }

        $covered = min((int) $coveredQb->getQuery()->getSingleScalarResult(), $total);
        $percent = round(($covered / $total) * 100, 1);
        return ['total' => $total, 'covered' => $covered, 'percent' => $percent];
    }

}
