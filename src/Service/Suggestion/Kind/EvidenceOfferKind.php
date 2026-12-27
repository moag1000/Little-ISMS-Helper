<?php

declare(strict_types=1);

namespace App\Service\Suggestion\Kind;

use App\Controller\EvidenceController;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Control;
use App\Entity\Document;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\SuggestionOrigin;
use App\Exception\Io\IoException;
use App\Service\Evidence\EvidenceCascadeInvalidationService;
use App\Service\ModuleConfigurationService;
use App\Service\Suggestion\AbstractSuggestionKind;
use App\Service\Suggestion\AssistantDraftSource;
use App\Service\Suggestion\AssistantOnlyKind;
use App\Service\Suggestion\StaleSuggestionException;
use App\Service\Suggestion\SuggestionDraft;
use App\Service\Suggestion\SuggestionText;
use App\Service\Suggestion\TargetAccess;
use App\Service\Upload\ProtectedUploads;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Evidence delivery (roadmap 1): a system or script of the organisation hands over a statement about a control
 * ("MFA is enforced for all accounts, seen 2026-12-01") through the MCP connection (`propose_draft`). It stays a
 * suggestion until a person accepts it in the queue. Accepting stores the statement as an evidence document
 * (a small JSON file below var/uploads, with its hash) and links it to the control — the same evidence the upload
 * on the control produces, so audit package, coverage and requirement evidence read it without a second path.
 *
 * What it never does: change the control's status, implementation or effectiveness, approve anything or fulfil a
 * requirement. The tool does not fetch from foreign systems; the sender delivers. Offered to the assistant
 * connection only (no button, no nightly run).
 */
final class EvidenceOfferKind extends AbstractSuggestionKind implements AssistantDraftSource, AssistantOnlyKind
{
    public const string KEY = 'evidence.offer';

    public const array RESULTS = ['ok', 'deviation', 'info'];

    /**
     * How long a delivered statement counts as current: it is refused when older than this at delivery, and an accepted
     * one reappears for re-verification ({@see \App\Service\Evidence\DeliveredEvidenceSource}) after this time.
     */
    public const int VALIDITY_MONTHS = 13;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProtectedUploads $uploads,
        private readonly SuggestionText $text,
        private readonly ModuleConfigurationService $modules,
        private readonly EvidenceCascadeInvalidationService $cascade,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function origin(): SuggestionOrigin
    {
        return SuggestionOrigin::Delivery;
    }

    public function decisionRoles(): array
    {
        return ['ROLE_ISB', 'ROLE_CISO'];
    }

    public function targetAccess(): TargetAccess
    {
        return TargetAccess::action(EvidenceController::class, 'upload');
    }

    /** Deliveries are read in the list (title names source, date and result); a person may accept many at once. */
    public function allowsBulk(): bool
    {
        return true;
    }

    public function queuesBesidePending(): bool
    {
        return true;
    }

    /** A newer delivery replaces a pending one of the same system only; other systems' statements stand side by side. */
    public function replacesPending(Suggestion $pending, SuggestionDraft $new): bool
    {
        return ($pending->getPayload()['source'] ?? null) === ($new->payload['source'] ?? '');
    }

    public function subjectClasses(): array
    {
        return [Control::class, ComplianceRequirementFulfillment::class];
    }

    public function supportsRecord(object $record): bool
    {
        return $record instanceof Control || $record instanceof ComplianceRequirementFulfillment;
    }

    /**
     * What the statement is about, in words: the control number, or framework and requirement number. A requirement
     * is delivered to through the organisation's own fulfilment row (the same record that holds its evidence), and
     * only while the compliance module is on for that organisation.
     */
    public static function labelOf(object $record): ?string
    {
        if ($record instanceof Control) {
            return (string) $record->getControlId();
        }
        if ($record instanceof ComplianceRequirementFulfillment) {
            $requirement = $record->getRequirement();

            return $requirement === null ? null : trim(($requirement->getFramework()?->getCode() ?? '') . ' ' . (string) $requirement->getRequirementId());
        }

        return null;
    }

    public function needsModel(): bool
    {
        return false;
    }

    /** The statement comes from the sender; there is nothing to draft from the data alone. */
    public function draftFor(Tenant $tenant, object $record): ?SuggestionDraft
    {
        return null;
    }

    public function assistantBrief(object $record): ?array
    {
        $label = self::labelOf($record);
        if ($label === null || !($record instanceof Control || $record instanceof ComplianceRequirementFulfillment)) {
            return null;
        }

        return [
            'instructions' => 'Deliver evidence for this ' . ($record instanceof Control ? 'control' : 'requirement') . '. Send data as JSON with the keys "source" (the system or script the '
                . 'statement comes from, e.g. "Identity provider"), "summary" (one to three sentences: what was checked and what was found), '
                . '"observed_at" (date of the check, YYYY-MM-DD, not in the future, at most ' . self::VALIDITY_MONTHS . ' months old), "result" (one of '
                . implode(', ', self::RESULTS) . ': ok = control works as stated, deviation = finding, info = context only) and '
                . 'optionally "reference" (https link to the report or ticket). Send no personal data (no names, mail addresses, account '
                . 'lists): counts and rates only. A person decides in the suggestion queue; nothing about the control changes before that, '
                . 'and accepting stores the statement as evidence only — status and effectiveness stay with the people responsible.',
            'facts' => $record instanceof Control
                ? sprintf('Control %s: %s', $label, (string) $record->getName())
                : sprintf('Requirement %s: %s', $label, (string) $record->getRequirement()?->getTitle()),
        ];
    }

    public function draftFromAssistant(Tenant $tenant, object $record, array $data, string $model): ?SuggestionDraft
    {
        $label = self::labelOf($record);
        if ($label === null || !method_exists($record, 'getId') || !is_int($record->getId())
            || ($record instanceof ComplianceRequirementFulfillment && !$this->recordsAllowed($record))) {
            return null;
        }
        $source = self::line($data['source'] ?? null, 120);
        $summary = self::line($data['summary'] ?? null, 1000);
        $result = is_string($data['result'] ?? null) ? $data['result'] : '';
        $observedAt = is_string($data['observed_at'] ?? null)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', trim($data['observed_at']))
            : false;
        if ($source === '' || $summary === '' || !in_array($result, self::RESULTS, true)
            || !$observedAt instanceof \DateTimeImmutable || $observedAt->format('Y-m-d') !== trim((string) $data['observed_at'])
            || $observedAt > new \DateTimeImmutable('today') || $observedAt < new \DateTimeImmutable('-' . self::VALIDITY_MONTHS . ' months')) {
            return null;
        }
        $reference = null;
        if (isset($data['reference']) && $data['reference'] !== '') {
            $reference = is_string($data['reference']) ? trim($data['reference']) : '';
            if (mb_strlen($reference) > 500 || !preg_match('#^https://[^\s<>"\']+$#i', $reference)) {
                return null;
            }
        }

        $day = $observedAt->format('Y-m-d');

        return new SuggestionDraft(
            subject: $record,
            title: $this->text->t($tenant, 'suggestions.text.evidence_offer.title', [
                '%control%' => $label,
                '%source%' => $source,
                '%date%' => $day,
                '%result%' => $this->text->t($tenant, 'suggestions.text.evidence_offer.result.' . $result),
            ]),
            rationale: $summary,
            payload: ['source' => $source, 'summary' => $summary, 'observed_at' => $day, 'result' => $result, 'reference' => $reference],
            dedupKey: sprintf('evidence:%s%d:%s:%s:%s', $record instanceof Control ? '' : 'r', $record->getId(), $source, $day, sha1($summary . '|' . $result)),
            model: $model,
        );
    }

    public function apply(Suggestion $suggestion, User $by, ?string $editedText): object
    {
        $class = (string) $suggestion->getSubjectClass();
        $subject = in_array($class, $this->subjectClasses(), true)
            ? $this->entityManager->find($class, (int) $suggestion->getSubjectId())
            : null;
        $label = $subject !== null ? self::labelOf($subject) : null;
        if ($label === null || !($subject instanceof Control || $subject instanceof ComplianceRequirementFulfillment)
            || $subject->getTenant() !== $suggestion->getTenant()
            || ($subject instanceof ComplianceRequirementFulfillment && !$this->recordsAllowed($subject))) {
            throw new StaleSuggestionException('record_gone');
        }
        $payload = $suggestion->getPayload();
        $tenant = $suggestion->getTenant();

        $statement = [
            ($subject instanceof Control ? 'control' : 'requirement') => $label,
            'source' => (string) ($payload['source'] ?? ''),
            'observed_at' => (string) ($payload['observed_at'] ?? ''),
            'result' => (string) ($payload['result'] ?? ''),
            'summary' => (string) ($payload['summary'] ?? ''),
            'reference' => $payload['reference'] ?? null,
            'delivered_through' => (string) $suggestion->getModel(),
            'accepted_by_user_id' => $by->getId(),
            'accepted_at' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ];
        $json = json_encode($statement, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stored = 'evidence-' . bin2hex(random_bytes(16)) . '.json';
        $directory = $this->uploads->directory(ProtectedUploads::DOCUMENTS);
        if (file_put_contents($directory . '/' . $stored, $json) === false) {
            throw new IoException('The evidence file could not be written.', $directory . '/' . $stored);
        }

        $document = new Document();
        $document->setTenant($tenant);
        $document->setFilename($stored);
        $document->setOriginalFilename(sprintf('nachweis-%s-%s.json', preg_replace('/[^a-z0-9]+/i', '-', $label) ?: 'nachweis', $statement['observed_at']));
        $document->setMimeType('application/json');
        $document->setFileSize(strlen($json));
        $document->setFilePath($this->uploads->storedPath(ProtectedUploads::DOCUMENTS, $stored));
        $document->setSha256Hash(hash('sha256', $json));
        $document->setCategory('evidence');
        $document->setDescription($this->text->t($tenant, 'suggestions.text.evidence_offer.description', [
            '%source%' => $statement['source'],
            '%date%' => $statement['observed_at'],
            '%result%' => $this->text->t($tenant, 'suggestions.text.evidence_offer.result.' . $statement['result']),
            '%summary%' => $statement['summary'],
        ]));
        $document->setEntityType($subject instanceof Control ? 'control' : 'requirement');
        $document->setEntityId($subject instanceof Control ? (int) $subject->getId() : (int) $subject->getRequirement()?->getId());
        $document->setUploadedBy($by);
        $this->entityManager->persist($document);
        $subject->addEvidenceDocument($document);
        if ($statement['result'] === 'deviation') {
            $this->cascade->flagDeliveredDeviation($subject);
        }

        return $document;
    }

    /** Requirement deliveries need the compliance module of the organisation (module switches apply to REST and MCP too). */
    private function recordsAllowed(ComplianceRequirementFulfillment $fulfillment): bool
    {
        $tenant = $fulfillment->getTenant();

        return $tenant !== null && $this->modules->isModuleActiveForTenant('compliance', $tenant);
    }

    private static function line(mixed $value, int $max): string
    {
        return is_string($value) ? trim(mb_substr(preg_replace('/\s+/u', ' ', $value) ?? '', 0, $max)) : '';
    }
}
