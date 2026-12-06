<?php

declare(strict_types=1);

namespace App\Service\Suggestion\Kind;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Controller\PolicyTopicController;
use App\Entity\Document;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\DocumentStatus;
use App\Enum\SuggestionOrigin;
use App\Lifecycle\LifecycleService;
use App\Repository\DocumentRepository;
use App\Service\PolicyWizard\SingleTopicPolicyRun;
use App\Service\Suggestion\AbstractSuggestionKind;
use App\Service\Suggestion\StaleSuggestionException;
use App\Service\Suggestion\SuggestionDraft;
use App\Service\Suggestion\SuggestionText;
use App\Service\Suggestion\TargetAccess;

/**
 * "Richtlinie zusammengelegt" (ISO 27001 7.5.3, A.5.1): a policy whose topic is now part of another policy
 * ({@see SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS}) would otherwise stay valid beside it and say the same
 * twice. Two steps, each decided by a person: first generate the receiving policy (it then contains the merged
 * text); once that version is approved, archive the merged policy. While the receiving policy waits for approval,
 * nothing is proposed. Nothing is archived on its own.
 */
final class PolicyMergedKind extends AbstractSuggestionKind
{
    public const string KEY = 'policy.merged';

    private const string WORKFLOW = 'document_lifecycle';
    private const string ARCHIVE = 'archive_on_supersession';

    public function __construct(
        private readonly DocumentRepository $documents,
        private readonly SingleTopicPolicyRun $singleTopicRun,
        private readonly LifecycleService $lifecycle,
        private readonly SuggestionText $text,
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
        // Generating needs the right of the generate action; archiving is checked again by the lifecycle (S21).
        return TargetAccess::action(PolicyTopicController::class, 'generate');
    }

    public function allowsBulk(): bool
    {
        return false;
    }

    public function generate(Tenant $tenant): iterable
    {
        $current = $this->documents->findCurrentGeneratedPolicies($tenant);
        foreach ($current as $merged) {
            $topic = $merged->getGeneratedFromTemplate()?->getTopic();
            $retired = SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS[(string) $topic] ?? null;
            if ($retired === null || $merged->getGeneratedFromTemplate()?->getStandard() !== SeedIsoPolicyTemplatesCommand::STANDARD) {
                continue;
            }
            $receiving = $this->receivingOf($current, $retired['into'], $retired['since']);
            $mergedTitle = self::titleOf($merged);

            if ($receiving === null) {
                yield new SuggestionDraft(
                    subject: $merged,
                    title: $this->text->t($tenant, 'suggestions.text.policy_merged.generate_title', ['%policy%' => $mergedTitle]),
                    rationale: $this->text->t($tenant, 'suggestions.text.policy_merged.generate_rationale', ['%policy%' => $mergedTitle]),
                    payload: ['step' => 'generate', 'into' => $retired['into']],
                    // One receiving policy for all policies merged into it.
                    dedupKey: 'policy.merged:generate:' . $retired['into'],
                );
                continue;
            }
            if (!self::isApproved($receiving)) {
                continue; // the merged policy stays valid until the receiving one is approved
            }
            $receivingTitle = self::titleOf($receiving);
            yield new SuggestionDraft(
                subject: $merged,
                title: $this->text->t($tenant, 'suggestions.text.policy_merged.archive_title', ['%policy%' => $mergedTitle]),
                rationale: $this->text->t($tenant, 'suggestions.text.policy_merged.archive_rationale', [
                    '%policy%' => $mergedTitle,
                    '%into%' => $receivingTitle,
                ]),
                payload: ['step' => 'archive', 'into' => $retired['into'], 'receiving' => $receiving->getId()],
            );
        }
    }

    public function apply(Suggestion $suggestion, User $by, ?string $editedText): object
    {
        $tenant = $suggestion->getTenant();
        $merged = $this->documents->find((int) $suggestion->getSubjectId());
        $topic = $merged?->getGeneratedFromTemplate()?->getTopic();
        $retired = SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS[(string) $topic] ?? null;
        if (!$merged instanceof Document || $merged->getTenant() !== $tenant || $retired === null
            || \in_array($merged->getStatus(), [DocumentStatus::Archived->value, DocumentStatus::Deleted->value], true)) {
            throw new StaleSuggestionException('policy_gone');
        }
        $payload = $suggestion->getPayload();
        $receiving = $this->receivingOf($this->documents->findCurrentGeneratedPolicies($tenant), $retired['into'], $retired['since']);

        if (($payload['step'] ?? null) === 'generate') {
            if ($receiving !== null) {
                throw new StaleSuggestionException('changed_meanwhile');
            }
            $ids = $this->singleTopicRun->generate($tenant, $by, $retired['into']);
            $draft = $ids !== [] ? $this->documents->find($ids[0]) : null;
            if (!$draft instanceof Document) {
                throw new StaleSuggestionException('template_gone');
            }

            return $draft;
        }

        if ($receiving === null || !self::isApproved($receiving) || $receiving->getId() !== ($payload['receiving'] ?? null)) {
            throw new StaleSuggestionException('changed_meanwhile');
        }
        $own = trim((string) $editedText);
        $reason = $own !== '' ? $own : $this->text->t($tenant, 'suggestions.text.policy_merged.archive_reason', [
            '%into%' => self::titleOf($receiving),
        ]);
        $this->lifecycle->transition($merged, self::WORKFLOW, self::ARCHIVE, $by, $reason);

        return $merged;
    }

    /**
     * The current receiving policy, if it was generated after the merge (only then it contains the merged text).
     *
     * @param list<Document> $current
     */
    private function receivingOf(array $current, string $into, string $since): ?Document
    {
        $from = new \DateTimeImmutable($since);
        foreach ($current as $document) {
            $template = $document->getGeneratedFromTemplate();
            if ($template?->getTopic() === $into && $template->getStandard() === SeedIsoPolicyTemplatesCommand::STANDARD
                && $document->getUploadedAt() !== null && $document->getUploadedAt() >= $from) {
                return $document;
            }
        }

        return null;
    }

    private static function isApproved(Document $document): bool
    {
        return \in_array($document->getStatus(), [DocumentStatus::Approved->value, DocumentStatus::Published->value], true);
    }

    private static function titleOf(Document $document): string
    {
        return (string) ($document->getSubstitutionVariables()['_title'] ?? $document->getOriginalFilename());
    }
}
