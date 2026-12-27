<?php

declare(strict_types=1);

namespace App\Service\Evidence;

use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Control;
use App\Entity\Document;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Repository\DocumentRepository;
use App\Repository\SuggestionRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\RecordLink;
use App\Service\ModuleConfigurationService;
use App\Service\Responsibility\Responsibility;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use App\Service\Suggestion\SuggestionText;
use Symfony\Contracts\Translation\TranslatorInterface;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Delivered evidence grows old (roadmap 1): an accepted delivery counts as current for
 * {@see EvidenceOfferKind::VALIDITY_MONTHS} months after its date of observation. Then it comes back to the people
 * responsible for the control in the My Day group "Evidence re-verification" (30 days ahead), until a newer accepted
 * delivery of the same system for the same control replaces it — so a monthly delivery that stays away reminds
 * without a reminder of its own. Archiving the evidence document closes the item (the system is retired).
 *
 * A delivery that reports a deviation does not wait for the validity: it is open at once, until a newer accepted delivery
 * of the same system replaces it (the same rule as for a statement that has aged) — so a finding reaches a person without a
 * flag nobody could clear.
 *
 * The control's status, effectiveness and the derived fulfilment are not touched: the item only asks a person to
 * look. The cascade of re-verification tasks (new document version) is a different trigger and stays as it is.
 */
final class DeliveredEvidenceSource implements DeadlineSource
{
    public function __construct(
        private readonly SuggestionRepository $suggestions,
        private readonly DocumentRepository $documents,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly ModuleConfigurationService $modules,
    ) {
    }

    public function slug(): string
    {
        return 'delivered_evidence';
    }

    public function label(): string
    {
        return 'Nachweis-Lieferungen';
    }

    public function requiredModule(): ?string
    {
        return null;
    }

    /**
     * The latest accepted delivery of every system per control, whose evidence document is still active.
     *
     * @return iterable<Suggestion>
     */
    public function findOpen(Tenant $tenant): iterable
    {
        $latest = [];
        foreach ($this->suggestions->findAcceptedByKind($tenant, EvidenceOfferKind::KEY) as $suggestion) {
            $observed = self::observedAt($suggestion);
            if ($observed === null || $suggestion->getSubjectId() === null
                || ($suggestion->getSubjectClass() === ComplianceRequirementFulfillment::class
                    && !$this->modules->isModuleActiveForTenant('compliance', $tenant))) {
                continue;
            }
            $key = $suggestion->getSubjectClass() . '#' . $suggestion->getSubjectId() . '|' . (string) ($suggestion->getPayload()['source'] ?? '');
            if (!isset($latest[$key]) || $observed > $latest[$key][0]) {
                $latest[$key] = [$observed, $suggestion];
            }
        }
        $open = array_map(static fn (array $row): Suggestion => $row[1], array_values($latest));

        $ids = array_filter(array_map(static fn (Suggestion $s): ?int => $s->getResultId(), $open));
        $archived = [];
        if ($ids !== []) {
            foreach ($this->documents->findBy(['id' => array_values($ids), 'tenant' => $tenant]) as $document) {
                if ($document->isArchived()) {
                    $archived[(int) $document->getId()] = true;
                }
            }
        }

        return array_values(array_filter($open, static fn (Suggestion $s): bool => !isset($archived[(int) $s->getResultId()])));
    }

    public function dueDateOf(object $item): DateTimeInterface
    {
        assert($item instanceof Suggestion);

        $observed = self::observedAt($item) ?? $item->getCreatedAt();

        // A reported deviation is due at once (the day it was observed); a statement that is fine ages.
        return self::isDeviation($item) ? $observed : $observed->modify(sprintf('+%d months', EvidenceOfferKind::VALIDITY_MONTHS));
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof Suggestion);
        $subject = $this->subjectOf($item);

        return $this->translator->trans('suggestions.text.evidence_offer.' . (self::isDeviation($item) ? 'deviation_title' : 'expired_title'), [
            '%control%' => $subject !== null ? (EvidenceOfferKind::labelOf($subject) ?? '') : '',
            '%source%' => (string) ($item->getPayload()['source'] ?? ''),
            '%date%' => (string) ($item->getPayload()['observed_at'] ?? ''),
        ], 'suggestions', SuggestionText::locale($item->getTenant()));
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof Suggestion);
        $id = $item->getResultId();
        $document = $id !== null ? $this->entityManager->find(Document::class, $id) : null;

        return !$document instanceof Document || $document->isArchived();
    }

    public function refId(object $item): int
    {
        assert($item instanceof Suggestion);

        return (int) $item->getId();
    }

    public function supports(object $item): bool
    {
        return $item instanceof Suggestion && $item->getKind() === EvidenceOfferKind::KEY;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof Suggestion);

        return Responsibility::ofRecord($this->subjectOf($item))->orRoles('ROLE_ISB', 'ROLE_CISO');
    }

    public function linkOf(object $item): ?RecordLink
    {
        assert($item instanceof Suggestion);
        if ($item->getSubjectClass() === Control::class && $item->getSubjectId() !== null) {
            return new RecordLink('app_soa_show', ['id' => $item->getSubjectId()]);
        }
        $subject = $this->subjectOf($item);

        $requirementId = $subject instanceof ComplianceRequirementFulfillment ? $subject->getRequirement()?->getId() : null;

        return $requirementId !== null ? new RecordLink('app_compliance_requirement_show', ['id' => $requirementId]) : null;
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'evidence_reverification_due', leadDays: 30, normReference: 'ISO 27001 7.5.3');
    }

    /** The control or the organisation's fulfilment row the delivery is about (only in the delivery's own organisation). */
    private function subjectOf(Suggestion $item): Control|ComplianceRequirementFulfillment|null
    {
        $class = $item->getSubjectClass();
        $subject = in_array($class, [Control::class, ComplianceRequirementFulfillment::class], true) && $item->getSubjectId() !== null
            ? $this->entityManager->find($class, $item->getSubjectId())
            : null;

        return ($subject instanceof Control || $subject instanceof ComplianceRequirementFulfillment) && $subject->getTenant() === $item->getTenant() ? $subject : null;
    }

    private static function isDeviation(Suggestion $suggestion): bool
    {
        return ($suggestion->getPayload()['result'] ?? null) === 'deviation';
    }

    private static function observedAt(Suggestion $suggestion): ?DateTimeImmutable
    {
        $day = $suggestion->getPayload()['observed_at'] ?? null;
        $date = is_string($day) ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;

        return $date instanceof DateTimeImmutable ? $date : null;
    }
}
