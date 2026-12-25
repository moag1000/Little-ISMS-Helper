<?php

declare(strict_types=1);

namespace App\Service\ComplianceWizard\Check\PolicyWizard\Privacy;

use App\Entity\ComplianceFramework;
use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\DocumentRepository;
use App\Service\ComplianceWizard\Check\PolicyWizard\PolicyWizardCheckInterface;
use App\Service\ComplianceWizard\Check\PolicyWizard\PolicyWizardCheckResult;

/**
 * ISO 27001 A.5.34 (privacy and protection of PII) — confirms the organisation's approved policy for the topic
 * exists when ISO 27001 AND GDPR are both in scope: the ISO policy "Richtlinie zum Datenschutz und zu rechtlichen
 * Anforderungen" (template `iso27001.privacy_pii`), approved or published, not archived. The check id and class name
 * stay from the former thin cross-reference document, which the generator no longer writes (2026-12-25: it listed
 * documents that do not exist).
 *
 * Outside the dual scope the check is vacuously satisfied.
 */
final class A534ThinHostPresentCheck implements PolicyWizardCheckInterface
{
    public const CHECK_ID = 'a534_thin_host_present';
    private const STANDARD = 'gdpr';
    private const POLICY_STANDARD = 'iso27001';
    private const TOPIC = 'privacy_pii';

    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly ComplianceFrameworkRepository $frameworkRepository,
    ) {
    }

    public function getCheckId(): string
    {
        return self::CHECK_ID;
    }

    public function getStandard(): string
    {
        return self::STANDARD;
    }

    public function run(?Tenant $tenant): PolicyWizardCheckResult
    {
        if ($tenant === null) {
            return new PolicyWizardCheckResult(
                checkId: self::CHECK_ID,
                score: 0.0,
                passed: false,
                details: ['reason' => 'no_tenant'],
            );
        }

        if (!$this->isIsoActive() || !$this->isGdprActive()) {
            // Outside dual scope — vacuously satisfied.
            return new PolicyWizardCheckResult(
                checkId: self::CHECK_ID,
                score: 100.0,
                passed: true,
                details: [
                    'iso_active' => $this->isIsoActive(),
                    'gdpr_active' => $this->isGdprActive(),
                    'reason' => 'policy_not_required_outside_dual_scope',
                ],
            );
        }

        $count = (int) $this->documentRepository->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->innerJoin('d.generatedFromTemplate', 't')
            ->where('d.tenant = :tenant')
            ->andWhere('d.status IN (:statuses)')
            ->andWhere('d.isArchived = false')
            ->andWhere('t.standard = :standard')
            ->andWhere('t.topic = :topic')
            ->setParameter('tenant', $tenant)
            ->setParameter('statuses', ['published', 'approved'])
            ->setParameter('standard', self::POLICY_STANDARD)
            ->setParameter('topic', self::TOPIC)
            ->getQuery()
            ->getSingleScalarResult();

        if ($count > 0) {
            return new PolicyWizardCheckResult(
                checkId: self::CHECK_ID,
                score: 100.0,
                passed: true,
                details: ['policy_documents' => $count],
            );
        }

        return new PolicyWizardCheckResult(
            checkId: self::CHECK_ID,
            score: 0.0,
            passed: false,
            details: ['policy_documents' => 0],
            gap: [
                'title' => sprintf('compliance_check.%s.fail_message', self::CHECK_ID),
                'priority' => 'high',
                'route' => 'app_policy_wizard_index',
                'translation_domain' => 'policy_wizard',
            ],
        );
    }

    private function isIsoActive(): bool
    {
        $framework = $this->frameworkRepository->findOneBy(['code' => 'ISO27001']);
        return $framework instanceof ComplianceFramework && $framework->isActive() === true;
    }

    private function isGdprActive(): bool
    {
        $framework = $this->frameworkRepository->findOneBy(['code' => 'GDPR']);
        return $framework instanceof ComplianceFramework && $framework->isActive() === true;
    }
}
