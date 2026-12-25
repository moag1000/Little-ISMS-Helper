<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Tenant;
use App\Repository\ControlRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Policy-Wizard — applies the explicit Annex-A applicability map collected
 * by {@see \App\Service\PolicyWizard\Step\RiskClassificationStep} to the
 * corresponding Control entities for the tenant.
 *
 * Hook point: {@see WizardOrchestrator::complete}, for a finished run that is not a sandbox run. An aborted run or a
 * preview writes nothing to the SoA.
 *
 * A control that a person excluded with a justification in the SoA is not put back to "applicable" by the map: the
 * wizard's toggles are pre-set, not decided one by one, so they must not undo a recorded decision. A control the
 * wizard newly sets to "not applicable" gets the run as its justification, so the SoA never shows an exclusion
 * without a reason. Controls absent from the map are left untouched.
 *
 * @see docs/plans/policy-wizard/05-architecture.md §4 (Annex-A applicability)
 */
final class AnnexAApplicabilityApplier implements AnnexAApplicabilityApplierInterface
{
    public function __construct(
        private readonly ControlRepository $controlRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Iterate the `[controlRef => bool]` map and flip Control.applicable for
     * every entry that resolves to a persisted Control in the tenant.
     *
     * @param array<string, bool> $applicabilityMap  Keys are ISO 27001 control
     *                                               IDs as stored in
     *                                               Control.controlId ("5.1",
     *                                               "8.12", …). Values are
     *                                               the desired applicable state.
     * @return array{updated: int, not_found: int, kept: int}   Stats for the caller/logs.
     */
    public function applyToTenant(Tenant $tenant, array $applicabilityMap, ?string $reason = null): array
    {
        $updated = 0;
        $notFound = 0;
        $kept = 0;

        foreach ($applicabilityMap as $controlRef => $desiredApplicable) {
            if (!is_string($controlRef) || $controlRef === '') {
                continue;
            }

            $control = $this->controlRepository->findByControlIdAndTenant($controlRef, $tenant);

            if ($control === null) {
                ++$notFound;
                $this->logger->debug('AnnexAApplicabilityApplier: control not found', [
                    'controlRef' => $controlRef,
                    'tenant_id' => $tenant->getId(),
                ]);
                continue;
            }

            $previous = $control->isApplicable();

            if ($previous === $desiredApplicable) {
                // No change — skip persist + audit overhead.
                continue;
            }

            if ($desiredApplicable && trim((string) $control->getJustification()) !== '') {
                ++$kept; // excluded by a person with a reason: not undone by a pre-set toggle
                continue;
            }

            $control->setApplicable($desiredApplicable);
            if (!$desiredApplicable && $reason !== null && trim((string) $control->getJustification()) === '') {
                $control->setJustification($reason);
            }
            ++$updated;

            if ($this->auditLogger !== null) {
                $this->auditLogger->logUpdate(
                    entityType: 'Control',
                    entityId: $control->getId(),
                    oldValues: ['applicable' => $previous],
                    newValues: ['applicable' => $desiredApplicable],
                    description: sprintf(
                        'Policy-Wizard RiskClassificationStep: Control %s applicable set to %s for tenant %d',
                        $controlRef,
                        $desiredApplicable ? 'true' : 'false',
                        (int) $tenant->getId(),
                    ),
                );
            }
        }

        $this->logger->info('AnnexAApplicabilityApplier finished', [
            'tenant_id' => $tenant->getId(),
            'updated' => $updated,
            'not_found' => $notFound,
            'kept' => $kept,
        ]);

        return ['updated' => $updated, 'not_found' => $notFound, 'kept' => $kept];
    }
}
