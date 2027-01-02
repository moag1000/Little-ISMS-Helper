<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use DateTimeInterface;
use DateTimeImmutable;
use App\Entity\Document;
use App\Entity\Person;
use App\Entity\Tenant;
use App\Enum\ManagementReviewStatus;
use App\Repository\ManagementReviewRepository;
use App\Service\OwnerResolver;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\User;
use App\Validator\Constraint\SameTenantOwner;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ManagementReviewRepository::class)]
class ManagementReview
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private ?string $title = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?DateTimeImmutable $reviewDate = null;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[SameTenantOwner]
    private Collection $participants;

    /**
     * Typed Person participants twin of the
     * Collection<User> `participants`. External board members /
     * auditors / consultants attend without an app login; surfacing
     * them here keeps the attendance roster complete without licence
     * inflation on User accounts.
     *
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'management_review_person_participants')]
    #[ORM\JoinColumn(name: 'management_review_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $personParticipants;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $changesRelevantToISMS = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackFromInterestedParties = null;

    /** ISO 27001 9.3.2 c — changes in needs and expectations of interested parties. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $interestedPartyNeedsChanges = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $auditResults = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $performanceEvaluation = null;

    // Bestehendes Feld bleibt für Abwärtskompatibilität erhalten
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $nonConformitiesStatus = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $correctiveActionsStatus = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $previousReviewActions = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $opportunitiesForImprovement = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resourceNeeds = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decisions = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $actionItems = null;

    #[ORM\Column(length: 50)]
    #[Assert\Choice(callback: [\App\Enum\ManagementReviewStatus::class, 'values'])]
    private string $status = 'planned';

    /**
     * Optimistic-locking version for Symfony Workflow / LifecycleService.
     * Required for safe concurrent status-transitions on
     * management_review_lifecycle (ISO 27001 Cl. 9.3 audit-trail integrity).
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeInterface $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    // Neue, formularkompatible Felder (Option B)
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reviewed_by_id', nullable: true)]
    #[SameTenantOwner]
    private ?User $reviewedBy = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?Person $reviewedByPerson = null;

    /** @var Collection<int, Person> */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'management_review_reviewed_by_deputies')]
    #[ORM\JoinColumn(name: 'management_review_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $reviewedByDeputyPersons;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $incidentsReview = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $risksReview = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $objectivesReview = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    // ── ISO 27001 §9.3 norm fields (T31.2.5) ──────────────────────────────

    /**
     * ISO 27001 §9.3 — top management took part. S28 (F-12): written by the step that
     * proves it (`management_review_lifecycle` complete, ROLE_TOP_MGMT), never ticked in a form.
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[\App\Attribute\ApiReadOnlyEvidence(writtenBy: 'management_review_lifecycle complete (LifecycleEvidenceStamper)')]
    private bool $topManagementAttended = false;

    /** Periodic review date — ≥1× per year required by §9.3 */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $nextReviewDate = null;

    /** Formal meeting-minutes document reference (§7.5.3) */
    #[ORM\ManyToOne(targetEntity: Document::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Document $meetingMinutesDocument = null;

    /** Treatment effectiveness — separate from risksReview; evaluates ROI of controls */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $riskTreatmentEffectiveness = null;

    /** InfoSec-Policy review outcome (§5.2) */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $policyReviewOutcome = null;

    /** Snapshot of framework compliance status (DORA/NIS2/ISO/BaFin) — gated on 'compliance' module */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $frameworkComplianceStatus = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->participants = new ArrayCollection();
        $this->reviewedByDeputyPersons = new ArrayCollection();
        $this->personParticipants = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getReviewDate(): ?DateTimeImmutable
    {
        return $this->reviewDate;
    }

    public function setReviewDate(?DateTimeInterface $reviewDate): static
    {
        $this->reviewDate = \App\Util\ImmutableDate::of($reviewDate);
        return $this;
    }

    /**
     * Days since reviewDate. Positive when in past, negative when future-dated, null when unset.
     */
    public function getDaysSinceReview(): ?int
    {
        if (!$this->reviewDate instanceof DateTimeInterface) {
            return null;
        }

        $diff = (new \DateTime())->diff($this->reviewDate);

        return $diff->invert ? $diff->days : -$diff->days;
    }

    /**
     * @return Collection<int, User>
     */
    public function getParticipants(): Collection
    {
        return $this->participants;
    }

    public function addParticipant(User $user): static
    {
        if (!$this->participants->contains($user)) {
            $this->participants->add($user);
        }
        return $this;
    }

    public function removeParticipant(User $user): static
    {
        $this->participants->removeElement($user);
        return $this;
    }

    /**
     * @return Collection<int, Person>
     */
    public function getPersonParticipants(): Collection
    {
        return $this->personParticipants;
    }

    public function addPersonParticipant(Person $person): static
    {
        if (!$this->personParticipants->contains($person)) {
            $this->personParticipants->add($person);
        }
        return $this;
    }

    public function removePersonParticipant(Person $person): static
    {
        $this->personParticipants->removeElement($person);
        return $this;
    }

    /**
     * Combined attendance count — application Users plus typed
     * Persons. Useful for ISMS audit reports where the total roster
     * matters more than the User/Person split.
     */
    public function getEffectiveParticipantCount(): int
    {
        return $this->participants->count() + $this->personParticipants->count();
    }

    /**
     * Combined attendance display: User full names then Person full
     * names. Empty list if neither slot is populated.
     *
     * @return list<string>
     */
    public function getEffectiveParticipantNames(): array
    {
        $names = [];
        foreach ($this->participants as $user) {
            $name = trim(($user->getFirstName() ?? '') . ' ' . ($user->getLastName() ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }
        foreach ($this->personParticipants as $person) {
            $fullName = $person->getFullName();
            if ($fullName !== null && $fullName !== '') {
                $names[] = $fullName;
            }
        }
        return $names;
    }

    public function getChangesRelevantToISMS(): ?string
    {
        return $this->changesRelevantToISMS;
    }

    public function setChangesRelevantToISMS(?string $changesRelevantToISMS): static
    {
        $this->changesRelevantToISMS = $changesRelevantToISMS;
        return $this;
    }

    public function getFeedbackFromInterestedParties(): ?string
    {
        return $this->feedbackFromInterestedParties;
    }

    public function setFeedbackFromInterestedParties(?string $feedbackFromInterestedParties): static
    {
        $this->feedbackFromInterestedParties = $feedbackFromInterestedParties;
        return $this;
    }

    public function getInterestedPartyNeedsChanges(): ?string
    {
        return $this->interestedPartyNeedsChanges;
    }

    public function setInterestedPartyNeedsChanges(?string $interestedPartyNeedsChanges): static
    {
        $this->interestedPartyNeedsChanges = $interestedPartyNeedsChanges;
        return $this;
    }

    public function getAuditResults(): ?string
    {
        return $this->auditResults;
    }

    public function setAuditResults(?string $auditResults): static
    {
        $this->auditResults = $auditResults;
        return $this;
    }

    public function getPerformanceEvaluation(): ?string
    {
        return $this->performanceEvaluation;
    }

    public function setPerformanceEvaluation(?string $performanceEvaluation): static
    {
        $this->performanceEvaluation = $performanceEvaluation;
        return $this;
    }

    public function getNonConformitiesStatus(): ?string
    {
        return $this->nonConformitiesStatus;
    }

    public function setNonConformitiesStatus(?string $nonConformitiesStatus): static
    {
        $this->nonConformitiesStatus = $nonConformitiesStatus;
        return $this;
    }

    public function getCorrectiveActionsStatus(): ?string
    {
        return $this->correctiveActionsStatus;
    }

    public function setCorrectiveActionsStatus(?string $correctiveActionsStatus): static
    {
        $this->correctiveActionsStatus = $correctiveActionsStatus;
        return $this;
    }

    public function getPreviousReviewActions(): ?string
    {
        return $this->previousReviewActions;
    }

    public function setPreviousReviewActions(?string $previousReviewActions): static
    {
        $this->previousReviewActions = $previousReviewActions;
        return $this;
    }

    public function getOpportunitiesForImprovement(): ?string
    {
        return $this->opportunitiesForImprovement;
    }

    public function setOpportunitiesForImprovement(?string $opportunitiesForImprovement): static
    {
        $this->opportunitiesForImprovement = $opportunitiesForImprovement;
        return $this;
    }

    public function getResourceNeeds(): ?string
    {
        return $this->resourceNeeds;
    }

    public function setResourceNeeds(?string $resourceNeeds): static
    {
        $this->resourceNeeds = $resourceNeeds;
        return $this;
    }

    public function getDecisions(): ?string
    {
        return $this->decisions;
    }

    public function setDecisions(?string $decisions): static
    {
        $this->decisions = $decisions;
        return $this;
    }

    public function getActionItems(): ?string
    {
        return $this->actionItems;
    }

    public function setActionItems(?string $actionItems): static
    {
        $this->actionItems = $actionItems;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(ManagementReviewStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?ManagementReviewStatus
    {
        return ManagementReviewStatus::tryFrom($this->status);
    }

    public function getCreatedAt(): ?DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function setTenant(?Tenant $tenant): static
    {
        $this->tenant = $tenant;
        return $this;
    }

    public function getReviewedBy(): ?User
    {
        return $this->reviewedBy;
    }

    public function setReviewedBy(?User $user): static
    {
        $this->reviewedBy = $user;
        return $this;
    }

    public function getReviewedByPerson(): ?Person
    {
        return $this->reviewedByPerson;
    }

    public function setReviewedByPerson(?Person $reviewedByPerson): static
    {
        $this->reviewedByPerson = $reviewedByPerson;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getReviewedByDeputyPersons(): Collection
    {
        return $this->reviewedByDeputyPersons;
    }

    public function addReviewedByDeputyPerson(Person $person): static
    {
        if (!$this->reviewedByDeputyPersons->contains($person)) {
            $this->reviewedByDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeReviewedByDeputyPerson(Person $person): static
    {
        $this->reviewedByDeputyPersons->removeElement($person);
        return $this;
    }

    public function getEffectiveReviewedBy(): ?string
    {
        return OwnerResolver::resolveEffective($this->reviewedBy, $this->reviewedByPerson);
    }

    /** @return list<string> */
    public function getAllReviewedByOwners(): array
    {
        return OwnerResolver::resolveAll($this->reviewedBy, $this->reviewedByPerson, $this->reviewedByDeputyPersons);
    }

    public function getIncidentsReview(): ?string
    {
        return $this->incidentsReview;
    }

    public function setIncidentsReview(?string $incidentsReview): static
    {
        $this->incidentsReview = $incidentsReview;
        return $this;
    }

    public function getRisksReview(): ?string
    {
        return $this->risksReview;
    }

    public function setRisksReview(?string $risksReview): static
    {
        $this->risksReview = $risksReview;
        return $this;
    }

    public function getObjectivesReview(): ?string
    {
        return $this->objectivesReview;
    }

    public function setObjectivesReview(?string $objectivesReview): static
    {
        $this->objectivesReview = $objectivesReview;
        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;
        return $this;
    }

    // ── ISO 27001 §9.3 norm fields (T31.2.5) ──────────────────────────────

    public function isTopManagementAttended(): bool
    {
        return $this->topManagementAttended;
    }

    public function setTopManagementAttended(bool $topManagementAttended): static
    {
        $this->topManagementAttended = $topManagementAttended;
        return $this;
    }

    public function getNextReviewDate(): ?DateTimeImmutable
    {
        return $this->nextReviewDate;
    }

    public function setNextReviewDate(?DateTimeImmutable $nextReviewDate): static
    {
        $this->nextReviewDate = $nextReviewDate;
        return $this;
    }

    public function getMeetingMinutesDocument(): ?Document
    {
        return $this->meetingMinutesDocument;
    }

    public function setMeetingMinutesDocument(?Document $meetingMinutesDocument): static
    {
        $this->meetingMinutesDocument = $meetingMinutesDocument;
        return $this;
    }

    public function getRiskTreatmentEffectiveness(): ?string
    {
        return $this->riskTreatmentEffectiveness;
    }

    public function setRiskTreatmentEffectiveness(?string $riskTreatmentEffectiveness): static
    {
        $this->riskTreatmentEffectiveness = $riskTreatmentEffectiveness;
        return $this;
    }

    public function getPolicyReviewOutcome(): ?string
    {
        return $this->policyReviewOutcome;
    }

    public function setPolicyReviewOutcome(?string $policyReviewOutcome): static
    {
        $this->policyReviewOutcome = $policyReviewOutcome;
        return $this;
    }

    public function getFrameworkComplianceStatus(): ?array
    {
        return $this->frameworkComplianceStatus;
    }

    public function setFrameworkComplianceStatus(?array $frameworkComplianceStatus): static
    {
        $this->frameworkComplianceStatus = $frameworkComplianceStatus;
        return $this;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
