<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Repository\WizardRunRepository;
use App\Service\ModuleConfigurationService;

/**
 * Generates one policy from what the organisation has already recorded, without the
 * seven wizard steps: the answers of its last completed run and its standards plus those the
 * organisation is subject to now, the values of the security profile and the duty calendar
 * ({@see VariableCollector}). The result is an ordinary draft of the document lifecycle,
 * so "Zur Prüfung" and "Freigeben" follow on the document page — three actions in all.
 *
 * Writes only the run and the draft; SoA and fulfilment move on approval (N0).
 */
final readonly class SingleTopicPolicyRun
{
    public function __construct(
        private WizardOrchestrator $orchestrator,
        private WizardRunRepository $runs,
        private ModuleConfigurationService $modules,
    ) {
    }

    /** @return list<int> ids of the generated documents (one per adopted standard with this topic) */
    public function generate(Tenant $tenant, User $user, string $topic): array
    {
        $previous = $this->runs->findLatestCompletedForTenant($tenant);
        $standards = $this->standardsFor($tenant, $previous);

        $run = $this->orchestrator->start($tenant, $user, $standards, WizardStepKeys::MODE_TARGETED);
        $inputs = $previous?->getInputs() ?? [];
        unset($inputs['sandbox_preview']);
        $inputs[WizardStepKeys::STEP_WELCOME] = ['standards' => $standards, 'mode' => WizardStepKeys::MODE_TARGETED];
        $run->setInputs($inputs);
        $run->setTargetedTopics([$topic]);

        return $this->orchestrator->complete($run)['document_ids'];
    }

    /**
     * The norms of a policy run today: those of the earlier run plus every norm the organisation is subject to now
     * (a norm added after that run, e.g. NIS-2 or DORA, belongs in the text; one it no longer is subject to is
     * not dropped silently, a person removes it in the wizard).
     *
     * @return list<string>
     */
    public function standardsFor(Tenant $tenant, ?WizardRun $previous): array
    {
        return array_values(array_unique([...($previous?->getStandardsAdopted() ?? []), ...$this->standardsOf($tenant)]));
    }

    /**
     * The standards the organisation is subject to.
     *
     * @return list<string>
     */
    public function standardsOf(Tenant $tenant): array
    {
        $standards = ['iso27001'];
        if ($tenant->isNis2Regulated()) {
            $standards[] = 'nis2';
        }
        if ($tenant->isDoraObligated()) {
            $standards[] = 'dora';
        }
        if ($this->modules->isModuleActiveForTenant('privacy', $tenant)) {
            $standards[] = 'gdpr';
        }

        return $standards;
    }
}
