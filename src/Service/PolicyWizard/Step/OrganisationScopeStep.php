<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard\Step;

use App\Entity\Tenant;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\TailoringFieldQualityValidator;
use App\Service\PolicyWizard\WizardStepKeys;

/**
 * Step 2 — Organisation & Scope.
 *
 * Captures the scope statement. The organisation's name is not asked: it comes from the
 * organisation record (legal name, else name) wherever a text names it, so there is one
 * place to change it. Climate-change wording is HARDCODED ON for ISO 27001 (architecture §6
 * Step 2; Auditor P1) — the wizard does NOT surface a toggle. It is recorded as
 * `climate_change_wording=true` on the inputs purely for the §11 auditor manifest.
 *
 * audit-defang gap #1 — runs every free-text input through the
 * {@see TailoringFieldQualityValidator} so 1-character placeholders or
 * "lorem ipsum" copy-pasta block forward navigation.
 */
final class OrganisationScopeStep extends AbstractStep
{
    public function __construct(
        private readonly ?TailoringFieldQualityValidator $tailoringValidator = null,
    ) {
    }

    public function key(): string
    {
        return WizardStepKeys::STEP_ORG_SCOPE;
    }

    /**
     * The persisted slot plus the organisation's name for display (read-only in the form).
     *
     * @return array<string, mixed>
     */
    public function defaults(WizardRun $run): array
    {
        $persisted = parent::defaults($run);
        $tenant = $run->getTenant();
        $name = $tenant instanceof Tenant ? trim((string) ($tenant->getLegalName() ?: $tenant->getName())) : '';
        $persisted['organisation_name'] = $name !== '' ? $name : null;

        return $persisted;
    }

    public function validate(WizardRun $run, array $input): array
    {
        $errors = [];

        $scopeStatement = isset($input['scope_statement']) && is_string($input['scope_statement'])
            ? trim($input['scope_statement'])
            : '';
        if ($scopeStatement === '') {
            $errors['scope_statement'][] = 'policy_wizard.error.scope_statement_required';
        } elseif (strlen($scopeStatement) < 30) {
            // Auditor §11.1 — tailoring fields need real text; a one-word
            // scope is an obvious rubber-stamp tell.
            $errors['scope_statement'][] = 'policy_wizard.error.scope_statement_too_short';
        }

        // audit-defang gap #1 — tailoring-field minimum quality.
        if ($this->tailoringValidator !== null) {
            $result = $this->tailoringValidator->validateTailoringInput('scope_statement', $scopeStatement);
            if (!$result['passed']) {
                foreach ($result['violations'] as $violationKey) {
                    $errors['scope_statement'][] = $violationKey;
                }
            }
        }

        // Climate-change wording always-on for any run that adopts ISO
        // 27001. Hardcoded — see Auditor P1 reversal in §6 Step 2.
        $climateOn = in_array('iso27001', $run->getStandardsAdopted() ?? [], true);

        return [
            'errors' => $errors,
            'normalised_input' => [
                'scope_statement' => $scopeStatement,
                'climate_change_wording' => $climateOn,
            ],
        ];
    }
}
