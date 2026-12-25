<?php

declare(strict_types=1);

namespace App\Service\PolicyParameter;

use App\Service\PolicyWizard\NormMap\WovenPolicyText;
use App\Service\PolicyWizard\Terms\PolicyTerms;
use App\Entity\Tenant;
use App\Repository\OrganizationSecurityProfileRepository;
use App\Repository\RecurringDutyRepository;
use App\Service\PolicyWizard\PolicyValueSources;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Renders the "Festgelegte Werte" section of a generated policy: every value the policy
 * text uses that the organisation sets somewhere else, with the place to change it.
 *
 * - policy parameters of the security profile (`{{ policy.* }}`), with the strongest
 *   framework obligation and its source;
 * - intervals of the duty calendar ({@see PolicyValueSources::DUTY_VARIABLES});
 * - the review interval of the document itself.
 *
 * Only values the template text actually uses get a row, so the section says where each
 * number in this policy comes from and nothing else. A value nobody set yet is named as
 * the default and where to set it. Returns an empty string when the text uses none.
 */
final readonly class PolicyParameterAnnexRenderer
{
    public function __construct(
        private OrganizationSecurityProfileRepository $profiles,
        private PolicyProfileManager $profileManager,
        private ParameterRegisterBuilder $registerBuilder,
        private TranslatorInterface $translator,
        private PolicyParameterCatalog $catalog,
        private ?RecurringDutyRepository $recurringDuties = null,
        private FrameworkConstraintChecker $constraints = new FrameworkConstraintChecker(),
        private ?PolicyTerms $terms = null,
    ) {
    }

    /**
     * @param list<string>         $frameworks   the standards adopted in the wizard run
     * @param string               $templateBody the raw template text, before substitution
     * @param array<string, mixed> $variables    the substituted values (review interval)
     * @param bool                 $reviewChosen whether the review interval was chosen, not the default
     */
    public function render(
        Tenant $tenant,
        array $frameworks,
        string $templateBody,
        array $variables,
        bool $reviewChosen = true,
    ): string {
        $t = fn (string $key, array $params = []): string => $this->translator->trans($key, $params, 'policy_wizard');
        $dash = '–';
        $rows = [];

        $tenantId = $tenant->getId();
        $profile = $tenantId !== null ? $this->profiles->findForTenant($tenantId) : null;
        $resolved = $this->profileManager->resolveAll($profile);
        foreach ($this->registerBuilder->build($frameworks, $resolved) as $row) {
            $interpolate = $this->catalog->get($row->paramKey)->templateSlot['interpolate'] ?? null;
            if (!\is_string($interpolate) || !PolicyValueSources::uses($templateBody, $interpolate)) {
                continue;
            }
            // A value nobody set stands in the text as an open marker; the table does not repeat it as a blank.
            if ($row->value === null) {
                continue;
            }
            $requirement = $row->authority !== null
                ? $t('annex.authority.' . $row->authority) . ($row->source !== null ? ': ' . $row->source : '')
                : $dash;
            // A value below what an adopted norm requires is said in the policy, not hidden.
            foreach ($frameworks as $framework) {
                $violation = $this->constraints->check($this->catalog->get($row->paramKey), $row->value, $framework);
                if ($violation !== null && $violation->isBlocking()) {
                    $requirement = $t('annex.not_met', [
                        '%source%' => $violation->source ?? strtoupper($framework),
                        '%required%' => $this->formatValue($row->paramKey, $violation->requiredMin),
                    ]);
                    break;
                }
            }
            $rows[] = [
                $this->localizedParamLabel($row->paramKey, $row->label),
                $this->formatValue($row->paramKey, $row->value),
                $t($profile?->getValue($row->paramKey) !== null ? 'annex.origin.profile' : 'annex.origin.profile_default'),
                $requirement,
            ];
        }

        $duties = $this->recurringDuties !== null ? $this->recurringDuties->findByTenantKeyed($tenant) : [];
        foreach (PolicyValueSources::DUTY_VARIABLES as $variable => $dutyKey) {
            if (!PolicyValueSources::uses($templateBody, $variable) || !isset($variables[$variable])) {
                continue;
            }
            $rows[] = [
                $this->translator->trans('recurring_duty.duty.' . $dutyKey . '.title', [], 'recurring_duty'),
                $t('annex.value.months', ['%count%' => $variables[$variable]]),
                $t(isset($duties[$dutyKey]) ? 'annex.origin.duty' : 'annex.origin.duty_default'),
                $dash,
            ];
        }

        $review = PolicyValueSources::REVIEW_INTERVAL;
        if (PolicyValueSources::uses($templateBody, $review) && isset($variables[$review])) {
            $rows[] = [
                $t('annex.row.review_interval'),
                $t('annex.value.months', ['%count%' => $variables[$review]]),
                $t($reviewChosen ? 'annex.origin.review' : 'annex.origin.review_default'),
                $dash,
            ];
        }

        // Open words ("unverzüglich") mean what the Leitlinie defines; named here, the number stands there only once.
        $words = $this->termWords(WovenPolicyText::resolveBlocks($templateBody, $frameworks));
        if ($words !== []) {
            $rows[] = [
                $t('annex.row.terms'),
                $t('annex.value.terms', ['%words%' => implode(', ', $words)]),
                $t('annex.origin.terms'),
                $dash,
            ];
        }

        if ($rows === []) {
            return '';
        }

        $md = '## ' . $t('annex.heading') . "\n\n" . $t('annex.intro') . "\n\n";
        $md .= '| ' . $t('annex.col.parameter') . ' | ' . $t('annex.col.value') . ' | '
            . $t('annex.col.origin') . ' | ' . $t('annex.col.requirement') . " |\n";
        $md .= "|---|---|---|---|\n";
        foreach ($rows as $cells) {
            $md .= '| ' . implode(' | ', array_map(static fn (string $c): string => str_replace('|', '/', $c), $cells)) . " |\n";
        }

        return rtrim($md);
    }

    /**
     * The term words the text uses, in catalogue order. None for the Leitlinie itself: it states the values.
     *
     * @return list<string>
     */
    private function termWords(string $templateBody): array
    {
        if ($this->terms === null || str_contains($templateBody, 'isms.term.')) {
            return [];
        }
        $locale = substr($this->translator->getLocale(), 0, 2);
        $found = [];
        foreach ($this->terms->words($locale) as $entry) {
            if (preg_match(PolicyTerms::pattern($entry['word'], $locale), $templateBody) === 1) {
                $found[$locale === 'de' ? '„' . $entry['word'] . '“' : '“' . $entry['word'] . '”'] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * Localizes the parameter name to the active translator locale via the
     * catalog's bilingual labels. Falls back to the register row's (German)
     * label, then the param key.
     */
    private function localizedParamLabel(string $paramKey, string $fallback): string
    {
        $locale = substr($this->translator->getLocale(), 0, 2);
        $labels = $this->catalog->get($paramKey)->labels;

        return $labels[$locale] ?? $fallback;
    }

    /**
     * Renders a human-readable label for an enum value (e.g. `all` →
     * "alle Konten") via `annex.value_label.<paramKey>.<value>`. Falls back to
     * the raw value when no label is registered (ints, unmapped enums) so the
     * canonical parameter value still shows.
     */
    private function formatValue(string $paramKey, mixed $value): string
    {
        if (is_bool($value)) {
            return $this->translator->trans(
                $value ? 'annex.value.bool_true' : 'annex.value.bool_false',
                [],
                'policy_wizard',
            );
        }

        $raw = (string) $value;
        $key = 'annex.value_label.' . $paramKey . '.' . $raw;
        $label = $this->translator->trans($key, [], 'policy_wizard');

        return $label === $key ? $raw : $label;
    }
}
