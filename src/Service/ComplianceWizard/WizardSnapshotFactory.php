<?php

declare(strict_types=1);

namespace App\Service\ComplianceWizard;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardSession;

/**
 * Builds the (unpersisted) WizardSession of a compliance-wizard snapshot from an assessment result.
 * Moved verbatim from ComplianceWizardController::snapshot(); the controller still persists it.
 */
final readonly class WizardSnapshotFactory
{
    /**
     * @param array<string, mixed> $result
     */
    public function build(string $wizard, Tenant $tenant, User $user, array $result): WizardSession
    {
        $session = new WizardSession();
        $session->setTenant($tenant);
        $session->setUser($user);
        $session->setWizardType(self::sessionType($wizard));
        $session->setStatus(WizardSession::STATUS_COMPLETED);
        $session->setCurrentStep(count($result['categories'] ?? []));
        $session->setTotalSteps(max(1, count($result['categories'] ?? [])));
        $session->setOverallScore((int) ($result['overall_score'] ?? 0));
        $session->setAssessmentResults($result['categories'] ?? []);
        $session->setRecommendations($result['recommendations'] ?? []);
        $session->setCriticalGaps($result['critical_gaps'] ?? []);
        $session->setCompletedCategories(array_keys($result['categories'] ?? []));
        $session->complete();

        return $session;
    }

    /**
     * Map wizard codes 1:1 to the WizardSession slot; unknown codes fall back to ISO 27001.
     */
    public static function sessionType(string $wizard): string
    {
        return in_array($wizard, WizardSession::ALL_WIZARDS, true)
            ? $wizard
            : WizardSession::WIZARD_ISO27001;
    }
}
