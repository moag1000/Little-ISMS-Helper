<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Entity\WizardRun;

/**
 * The review interval of one generated policy, from one rule for the document and its text:
 * the policy's own override (step "Lebenszyklus"), the step's default, the interval of step
 * "Risiko"; nothing chosen = the document default. The approval stamps `nextReviewDate` from
 * the document's interval ({@see \App\EventListener\DocumentApprovalListener}), so the text
 * never states another interval than the one "Mein Tag" reminds on.
 */
final class PolicyReviewInterval
{
    /** The interval chosen in the wizard for this policy, null when none was chosen. */
    public static function chosen(WizardRun $run, PolicyTemplate $template): ?int
    {
        $inputs = $run->getInputs() ?? [];
        $lifecycle = \is_array($inputs[WizardStepKeys::STEP_LIFECYCLE] ?? null) ? $inputs[WizardStepKeys::STEP_LIFECYCLE] : [];
        $risk = \is_array($inputs[WizardStepKeys::STEP_RISK_CLASSIFICATION] ?? null)
            ? $inputs[WizardStepKeys::STEP_RISK_CLASSIFICATION]
            : [];
        $overrides = \is_array($lifecycle['per_policy_overrides'] ?? null) ? $lifecycle['per_policy_overrides'] : [];

        foreach ([
            $overrides[$template->getKey() ?? ''] ?? null,
            $lifecycle['default_review_interval_months'] ?? null,
            $risk['review_interval_months'] ?? null,
        ] as $months) {
            if (\is_int($months) && $months >= 1) {
                return $months;
            }
        }

        return null;
    }

    public static function apply(Document $document, WizardRun $run, PolicyTemplate $template): void
    {
        $months = self::chosen($run, $template);
        if ($months !== null) {
            $document->setReviewIntervalMonths($months);
        }
    }

    /**
     * @param array<string, mixed> $variables the run's variables
     *
     * @return array<string, mixed> the same with this policy's own review interval
     */
    public static function variablesFor(WizardRun $run, PolicyTemplate $template, array $variables): array
    {
        $variables[PolicyValueSources::REVIEW_INTERVAL] = self::chosen($run, $template)
            ?? Document::DEFAULT_REVIEW_INTERVAL_MONTHS;

        return $variables;
    }
}
