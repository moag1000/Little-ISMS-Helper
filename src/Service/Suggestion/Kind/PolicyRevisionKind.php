<?php

declare(strict_types=1);

namespace App\Service\Suggestion\Kind;

use App\Controller\PolicyTopicController;
use App\Entity\Document;
use App\Enum\DocumentStatus;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\SuggestionOrigin;
use App\Repository\DocumentRepository;
use App\Service\PolicyParameter\PolicyParameterCatalog;
use App\Service\PolicyWizard\NormMap\WovenPolicyText;
use App\Service\PolicyWizard\PolicyTextFingerprint;
use App\Service\PolicyWizard\PolicyTranslationDomains;
use App\Service\PolicyWizard\PolicyValueSources;
use App\Service\PolicyWizard\SingleTopicPolicyRun;
use App\Service\PolicyWizard\VariableCollector;
use App\Service\Suggestion\AbstractSuggestionKind;
use App\Service\Suggestion\StaleSuggestionException;
use App\Service\Suggestion\SuggestionDraft;
use App\Service\Suggestion\SuggestionText;
use App\Service\Suggestion\TargetAccess;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Richtlinie überarbeiten" (ISO 27001 5.2, 7.5.2, A.5.1): a value a generated policy
 * states has changed where it is set — an interval in the duty calendar, a parameter of
 * the security profile — so the text no longer says what the organisation does. Compares
 * what the policy was generated with against what the same run would give today; nothing
 * is rewritten on its own. Accepting generates the policy again: a draft is updated in
 * place, an approved policy gets a new draft that replaces it only once it is approved.
 */
final class PolicyRevisionKind extends AbstractSuggestionKind
{
    /** The change entry for "the template wording changed" (the stored fingerprint of the text, see PolicyTextFingerprint). */
    private const string TEXT_CHANGE = '_text_hash';

    public const string KEY = 'policy.revision';

    public function __construct(
        private readonly DocumentRepository $documents,
        private readonly VariableCollector $variables,
        private readonly PolicyParameterCatalog $parameters,
        private readonly SingleTopicPolicyRun $singleTopicRun,
        private readonly SuggestionText $text,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function origin(): SuggestionOrigin
    {
        return SuggestionOrigin::Rule;
    }

    public function decisionRoles(): array
    {
        return ['ROLE_CISO', 'ROLE_ISB'];
    }

    public function targetAccess(): TargetAccess
    {
        return TargetAccess::action(PolicyTopicController::class, 'generate');
    }

    public function allowsBulk(): bool
    {
        return false;
    }

    public function generate(Tenant $tenant): iterable
    {
        foreach ($this->documents->findCurrentGeneratedPolicies($tenant) as $document) {
            // In review the reviewers decide on the text they were sent; the suggestion follows after.
            if ($document->getStatus() === DocumentStatus::InReview->value) {
                continue;
            }
            $changes = $this->changes($document);
            if ($changes === []) {
                continue;
            }
            $title = (string) ($document->getSubstitutionVariables()['_title'] ?? $document->getOriginalFilename());
            $lines = array_map(
                fn (array $c): string => $c['variable'] === self::TEXT_CHANGE
                    ? $this->text->t($tenant, 'suggestions.text.policy_revision.text_changed')
                    : $this->text->t($tenant, 'suggestions.text.policy_revision.change', [
                        '%value%' => $c['label'],
                        '%from%' => $c['from'],
                        '%to%' => $c['to'],
                    ]),
                $changes,
            );

            $rationale = $this->text->t($tenant, 'suggestions.text.policy_revision.rationale', [
                '%changes%' => implode('; ', $lines),
            ]);
            if ($document->hasPostGenerationEdits()) {
                // Hand edits never vanish unseen: the text says what happens to them before anyone accepts.
                $edited = $document->getPolicyBodyEditedAt();
                $rationale .= ' ' . $this->text->t(
                    $tenant,
                    $document->getStatus() === DocumentStatus::Draft->value
                        ? 'suggestions.text.policy_revision.hand_edited_draft'
                        : 'suggestions.text.policy_revision.hand_edited_approved',
                    ['%date%' => $edited?->format('d.m.Y') ?? ''],
                );
            }

            yield new SuggestionDraft(
                subject: $document,
                title: $this->text->t($tenant, 'suggestions.text.policy_revision.title', ['%policy%' => $title]),
                rationale: $rationale,
                payload: ['changes' => array_column($changes, 'to', 'variable')],
            );
        }
    }

    public function apply(Suggestion $suggestion, User $by, ?string $editedText): object
    {
        $document = $this->documents->find((int) $suggestion->getSubjectId());
        $topic = $document?->getGeneratedFromTemplate()?->getTopic();
        if (!$document instanceof Document || $document->getTenant() !== $suggestion->getTenant() || $topic === null) {
            throw new StaleSuggestionException('policy_gone');
        }
        if ($document->getStatus() === DocumentStatus::InReview->value) {
            throw new StaleSuggestionException('policy_in_review');
        }
        $now = array_column($this->changes($document), 'to', 'variable');
        if ($now === [] || $now != ($suggestion->getPayload()['changes'] ?? null)) {
            throw new StaleSuggestionException('changed_meanwhile');
        }
        $ids = $this->singleTopicRun->generate($suggestion->getTenant(), $by, $topic);
        $draft = $ids !== [] ? $this->documents->find($ids[0]) : null;
        if (!$draft instanceof Document) {
            throw new StaleSuggestionException('template_gone');
        }

        return $draft;
    }

    /**
     * Values the policy states that are set elsewhere and differ today.
     *
     * @return list<array{variable: string, label: string, from: string, to: string}>
     */
    private function changes(Document $document): array
    {
        $run = $document->getGeneratedFromWizardRun();
        $stored = $document->getSubstitutionVariables() ?? [];
        $tenant = $document->getTenant();
        if ($run === null || $tenant === null) {
            return [];
        }
        $template = $document->getGeneratedFromTemplate();
        // The norms of the run plus those the organisation is subject to since (a later NIS-2 or DORA changes the text).
        $norms = $this->singleTopicRun->standardsFor($tenant, $run);
        $body = $template !== null ? WovenPolicyText::resolveBlocks((string) PolicyTranslationDomains::translate(
            $this->translator,
            $template->getBodyTranslationKey() ?? '',
            (string) $template->getStandard(),
        ), $norms) : '';
        $current = $this->variables->collectFor($run);

        $changes = [];
        foreach ($this->trackedLabels($tenant) as $variable => $label) {
            if (!PolicyValueSources::uses($body, $variable)
                || !\array_key_exists($variable, $stored) || !\array_key_exists($variable, $current)) {
                continue; // the text does not state it, or did not when it was generated
            }
            if ((string) $stored[$variable] !== (string) $current[$variable]) {
                $changes[] = [
                    'variable' => $variable,
                    'label' => $label,
                    'from' => (string) $stored[$variable],
                    'to' => (string) $current[$variable],
                ];
            }
        }

        // The template wording was reworked since the policy was generated (no fingerprint = generated before it existed).
        $fingerprint = $template !== null
            ? PolicyTextFingerprint::of($this->translator, $template, $norms)
            : null;
        if ($fingerprint !== null && ($stored[self::TEXT_CHANGE] ?? null) !== $fingerprint) {
            $changes[] = [
                'variable' => self::TEXT_CHANGE,
                'label' => '',
                'from' => (string) ($stored[self::TEXT_CHANGE] ?? ''),
                'to' => $fingerprint,
            ];
        }

        return $changes;
    }

    /** @return array<string, string> variable => name of the value */
    private function trackedLabels(Tenant $tenant): array
    {
        $labels = [];
        $locale = SuggestionText::locale($tenant);
        foreach (PolicyValueSources::DUTY_VARIABLES as $variable => $dutyKey) {
            $labels[$variable] = $this->translator->trans(
                'recurring_duty.duty.' . $dutyKey . '.title',
                [],
                'recurring_duty',
                $locale,
            );
        }
        foreach ($this->parameters->all() as $key => $definition) {
            $variable = $definition->templateSlot['interpolate'] ?? null;
            if (\is_string($variable)) {
                $labels[$variable] = $definition->labels[$locale] ?? $key;
            }
        }

        return $labels;
    }
}
