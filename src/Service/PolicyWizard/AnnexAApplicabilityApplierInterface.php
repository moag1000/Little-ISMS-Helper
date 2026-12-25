<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Tenant;

/**
 * Contract for applying the Annex-A applicability map (collected by
 * RiskClassificationStep) to the tenant's Control entities.
 *
 * Extracted as an interface so orchestrator tests can mock the dependency
 * without needing to stub the final concrete implementation.
 */
interface AnnexAApplicabilityApplierInterface
{
    /**
     * @param array<string, bool> $applicabilityMap controlRef => bool
     * @param string|null $reason written as the justification of every control newly set to "not applicable"
     *                            (only where none stands yet)
     * @return array{updated: int, not_found: int, kept: int} kept = controls with a recorded justification that the
     *                            map would have put back to "applicable"; they stay as a person decided
     */
    public function applyToTenant(Tenant $tenant, array $applicabilityMap, ?string $reason = null): array;
}
