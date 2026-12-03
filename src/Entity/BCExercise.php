<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use App\Attribute\PersonalDataResource;
use DateTimeInterface;
use DateTimeImmutable;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;

use App\Enum\BCExerciseStatus;
use App\Attribute\RequiresModule;
use App\Repository\BCExerciseRepository;
use App\Service\OwnerResolver;
use App\State\TenantAwareStateProcessor;
use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\User;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Attribute\SerializedName;
use App\Attribute\ManagerOrResponsibleField;

/**
 * BC Exercise/Test Entity for ISO 22301
 *
 * Documents BC plan testing, exercises, and drills
 */
#[RequiresModule('bcm')]
// S39: legacy free-text lists of participants and observers name people (GDPR Art. 5 (1) c, 25).
#[PersonalDataResource(fields: ['participants', 'observers'])]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('API_VIEW', object)"),
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Post(securityPostDenormalize: "is_granted('API_CREATE', object)"),
        new Put(security: "is_granted('API_EDIT', object)"),
        new Delete(security: "is_granted('API_DELETE', object)"),
    ],
    normalizationContext: ['groups' => ['bc_exercise:read']],
    denormalizationContext: ['groups' => ['bc_exercise:write']],
    processor: TenantAwareStateProcessor::class
)]
#[ORM\Entity(repositoryClass: BCExerciseRepository::class)]
#[ORM\Table(name: 'bc_exercise')]
#[ORM\Index(name: 'idx_bc_exercise_type', columns: ['exercise_type'])]
#[ORM\Index(name: 'idx_bc_exercise_date', columns: ['exercise_date'])]
#[ORM\Index(name: 'idx_bc_exercise_status', columns: ['status'])]
#[ORM\Index(name: 'idx_bc_exercise_tenant', columns: ['tenant_id'])]
#[ORM\HasLifecycleCallbacks]
class BCExercise
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['bc_exercise:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['bc_exercise:read'])]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'bc_exercise.validation.name_required')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $name = null;

    /**
     * Type of exercise:
     * - tabletop: Discussion-based exercise
     * - walkthrough: Step-by-step review
     * - simulation: Simulated incident
     * - full_test: Complete activation test
     * - component_test: Test of specific component
     */
    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['tabletop', 'walkthrough', 'simulation', 'full_test', 'component_test'])]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $exerciseType = 'tabletop';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $description = null;

    /**
     * BC Plan(s) being tested
     *
     * @var Collection<int, BusinessContinuityPlan>
     */
    #[ORM\ManyToMany(targetEntity: BusinessContinuityPlan::class)]
    #[ORM\JoinTable(name: 'bc_exercise_plan')]
    #[Groups(['bc_exercise:read'])]
    private Collection $testedPlans;

    /**
     * Scope and objectives
     */
    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'bc_exercise.validation.scope_required')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $scope = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'bc_exercise.validation.objectives_required')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $objectives = null;

    /**
     * Exercise scenario
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $scenario = null;

    /**
     * Exercise date
     */
    #[ORM\Column(type: Types::DATE_MUTABLE)]
    #[Assert\NotNull]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?DateTimeInterface $exerciseDate = null;

    /**
     * Duration in hours
     */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Range(min: 1, max: 168)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?int $durationHours = null;

    /**
     * @deprecated since 2026-05-25 — use participantPersons (typed M2M collection).
     *             Free-text
     *             participant lists had no referential integrity, no link to
     *             Person stammdaten, no audit trail. Kept as legacy fallback
     *             during transition; will be dropped once data is backfilled.
     *             No longer NotBlank — the form validator enforces that at
     *             least one of legacy/typed is provided.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $participants = null;

    /**
     * Typed exercise participants as a Collection<Person>.
     * Replaces the legacy free-text `participants` textarea.
     *
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'bc_exercise_participant_person')]
    #[ORM\JoinColumn(name: 'bc_exercise_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?Collection $participantPersons = null;

    /**
     * DataReuse Pattern A: typed facilitator as application User.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'facilitator_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?User $facilitatorUser = null;

    /**
     * DataReuse Pattern A: typed facilitator as Stammdaten Person.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'facilitator_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?Person $facilitatorPerson = null;

    /**
     * Typed exercise leader. Application
     * User (employee with login). Optional — without it the facilitator
     * leads the exercise.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'exercise_leader_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?User $exerciseLeaderUser = null;

    /**
     * Typed exercise leader as Person
     * (external BC consultant without app login is the typical case).
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'exercise_leader_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?Person $exerciseLeaderPerson = null;

    /**
     * @deprecated since 2026-05-25 — use observerPersons (typed M2M collection).
     *             See $participants docblock for rationale. Kept as legacy
     *             fallback during transition; will be dropped once data is
     *             backfilled.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $observers = null;

    /**
     * Typed observers as a Collection<Person>.
     *
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'bc_exercise_observer_person')]
    #[ORM\JoinColumn(name: 'bc_exercise_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[SameTenantOwner]
    private ?Collection $observerPersons = null;

    /**
     * Status: planned, in_progress, completed, cancelled
     */
    #[ORM\Column(length: 50)]
    #[Assert\Choice(choices: ['planned', 'in_progress', 'completed', 'cancelled'])]
    #[Groups(['bc_exercise:read'])]
    private string $status = 'planned';

    /**
     * Optimistic-locking version for Symfony Workflow / LifecycleService.
     * Required for safe concurrent status-transitions on bc_exercise_lifecycle
     * (ISO 22301 Cl. 8.5 — BC-Übung als Audit-Evidenz).
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * Results and observations
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $results = null;

    /**
     * What went well (WWW)
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $whatWentWell = null;

    /**
     * Areas for improvement (AFI)
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $areasForImprovement = null;

    /**
     * Findings (issues discovered)
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $findings = null;

    /**
     * Action items resulting from exercise
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $actionItems = null;

    /**
     * Lessons learned
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $lessonsLearned = null;

    /**
     * Plan updates required (based on findings)
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?string $planUpdatesRequired = null;

    /**
     * Plans specifically tested in this exercise (alias: bcPlansTested) — ISO 22301 §8.6 a
     * (testedPlans is the canonical M2M; bcPlansTested references same collection for BCM-Specialist naming)
     */

    /**
     * Actual RTO achieved during exercise — ISO 22301 §8.6 d (hours)
     */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Groups(['bc_exercise:read']), \App\Attribute\ApiReadOnlyEvidence('exercise form (ISO 22301 8.5)')]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $actualRtoAchieved = null;

    /**
     * Actual RPO achieved during exercise — ISO 22301 §8.6 d (hours)
     */
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Groups(['bc_exercise:read']), \App\Attribute\ApiReadOnlyEvidence('exercise form (ISO 22301 8.5)')]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?string $actualRpoAchieved = null;

    /**
     * Evidence artifacts for audit — array of document references / filenames
     * [{type: 'photo'|'log'|'report'|'screenshot', reference: string, description: string}, ...]
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    private ?array $evidenceArtifacts = null;

    /**
     * Success criteria met (JSON) — ISO 22301 §8.6 c
     * {
     *   "rtoMet": true,
     *   "rpoMet": true,
     *   "communicationEffective": true,
     *   "teamPrepared": false
     * }
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?array $successCriteria = null;

    /**
     * Overall success rating (1-5)
     */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\Range(min: 1, max: 5)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[ManagerOrResponsibleField('exercise result: ISO 22301 8.5, set by the BCM officer or the exercise leader')]
    #[\App\Attribute\FrozenInEndState('ISO 22301 8.5: the result of a completed exercise is evidence')]
    private ?int $successRating = null;

    /**
     * Report completed
     */
    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['bc_exercise:read']), \App\Attribute\ApiReadOnlyEvidence('exercise form (ISO 22301 8.5)')]
    private bool $reportCompleted = false;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['bc_exercise:read', 'bc_exercise:write'])]
    #[ManagerOrResponsibleField('exercise result: ISO 22301 8.5, set by the BCM officer or the exercise leader')]
    private ?DateTimeInterface $reportDate = null;

    /**
     * Documents related to this exercise
     *
     * @var Collection<int, Document>
     */
    #[ORM\ManyToMany(targetEntity: Document::class)]
    #[ORM\JoinTable(name: 'bc_exercise_document')]
    #[Groups(['bc_exercise:read'])]
    private Collection $documents;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['bc_exercise:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['bc_exercise:read'])]
    private ?DateTimeInterface $updatedAt = null;

    /**
     * BSI-Standard 200-4 Übungs-Logbuch
     * Nullable: a BCExercise can exist without a log entry yet.
     */
    #[ORM\OneToOne(targetEntity: Bsi2004ExerciseLog::class, mappedBy: 'bcExercise', cascade: ['persist'])] // S29: the exercise record stays
    private ?Bsi2004ExerciseLog $exerciseLog = null;

    public function __construct()
    {
        $this->testedPlans = new ArrayCollection();
        $this->documents = new ArrayCollection();
        $this->participantPersons = new ArrayCollection();
        $this->observerPersons = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * S12 / ISO 22301 8.5: "report completed" is derived, never ticked by
     * hand — the exercise is completed (lifecycle, four eyes) and its report
     * is there (results and report date).
     */
    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function deriveReportCompleted(): void
    {
        $this->reportCompleted = $this->status === BCExerciseStatus::Completed->value
            && $this->reportDate instanceof DateTimeInterface
            && trim((string) $this->results) !== '';
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updateTimestamps(): void
    {
        $this->updatedAt = new DateTimeImmutable();
        if (!$this->createdAt instanceof DateTimeInterface) {
            $this->createdAt = new DateTimeImmutable();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getExerciseType(): ?string
    {
        return $this->exerciseType;
    }

    public function setExerciseType(?string $exerciseType): static
    {
        $this->exerciseType = $exerciseType;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    /**
     * @return Collection<int, BusinessContinuityPlan>
     */
    public function getTestedPlans(): Collection
    {
        return $this->testedPlans;
    }

    public function addTestedPlan(BusinessContinuityPlan $businessContinuityPlan): static
    {
        if (!$this->testedPlans->contains($businessContinuityPlan)) {
            $this->testedPlans->add($businessContinuityPlan);
        }
        return $this;
    }

    public function removeTestedPlan(BusinessContinuityPlan $businessContinuityPlan): static
    {
        $this->testedPlans->removeElement($businessContinuityPlan);
        return $this;
    }

    public function getScope(): ?string
    {
        return $this->scope;
    }

    public function setScope(?string $scope): static
    {
        $this->scope = $scope;
        return $this;
    }

    public function getObjectives(): ?string
    {
        return $this->objectives;
    }

    public function setObjectives(?string $objectives): static
    {
        $this->objectives = $objectives;
        return $this;
    }

    public function getScenario(): ?string
    {
        return $this->scenario;
    }

    public function setScenario(?string $scenario): static
    {
        $this->scenario = $scenario;
        return $this;
    }

    public function getExerciseDate(): ?DateTimeInterface
    {
        return $this->exerciseDate;
    }

    public function setExerciseDate(?DateTimeInterface $exerciseDate): static
    {
        $this->exerciseDate = $exerciseDate;
        return $this;
    }

    public function getDurationHours(): ?int
    {
        return $this->durationHours;
    }

    public function setDurationHours(?int $durationHours): static
    {
        $this->durationHours = $durationHours;
        return $this;
    }

    /** @deprecated since 2026-05-25 — use getParticipantPersons() */
    public function getParticipants(): ?string
    {
        return $this->participants;
    }

    /** @deprecated since 2026-05-25 — use addParticipantPerson() / removeParticipantPerson() */
    public function setParticipants(?string $participants): static
    {
        $this->participants = $participants;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getParticipantPersons(): Collection
    {
        return $this->participantPersons ??= new ArrayCollection();
    }

    public function addParticipantPerson(Person $person): static
    {
        if (!$this->getParticipantPersons()->contains($person)) {
            $this->getParticipantPersons()->add($person);
        }
        return $this;
    }

    public function removeParticipantPerson(Person $person): static
    {
        $this->getParticipantPersons()->removeElement($person);
        return $this;
    }

    public function getFacilitatorUser(): ?User
    {
        return $this->facilitatorUser;
    }

    public function setFacilitatorUser(?User $facilitatorUser): static
    {
        $this->facilitatorUser = $facilitatorUser;
        return $this;
    }

    public function getFacilitatorPerson(): ?Person
    {
        return $this->facilitatorPerson;
    }

    public function setFacilitatorPerson(?Person $facilitatorPerson): static
    {
        $this->facilitatorPerson = $facilitatorPerson;
        return $this;
    }

    /**
     * Facilitator's name: the User, else the Person (API: `facilitator`, read-only).
     */
    #[Groups(['bc_exercise:read'])]
    #[SerializedName('facilitator')]
    public function getEffectiveFacilitatorName(): ?string
    {
        return OwnerResolver::resolveEffective(
            $this->facilitatorUser,
            $this->facilitatorPerson,
        );
    }

    public function getExerciseLeaderUser(): ?User
    {
        return $this->exerciseLeaderUser;
    }

    public function setExerciseLeaderUser(?User $exerciseLeaderUser): static
    {
        $this->exerciseLeaderUser = $exerciseLeaderUser;
        return $this;
    }

    public function getExerciseLeaderPerson(): ?Person
    {
        return $this->exerciseLeaderPerson;
    }

    public function setExerciseLeaderPerson(?Person $exerciseLeaderPerson): static
    {
        $this->exerciseLeaderPerson = $exerciseLeaderPerson;
        return $this;
    }

    /**
     * Effective exercise leader name — User → Person, else the facilitator.
     */
    public function getEffectiveExerciseLeaderName(): ?string
    {
        return OwnerResolver::resolveEffective(
            $this->exerciseLeaderUser,
            $this->exerciseLeaderPerson,
        ) ?? $this->getEffectiveFacilitatorName();
    }

    /** @deprecated since 2026-05-25 — use getObserverPersons() */
    public function getObservers(): ?string
    {
        return $this->observers;
    }

    /** @deprecated since 2026-05-25 — use addObserverPerson() / removeObserverPerson() */
    public function setObservers(?string $observers): static
    {
        $this->observers = $observers;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getObserverPersons(): Collection
    {
        return $this->observerPersons ??= new ArrayCollection();
    }

    public function addObserverPerson(Person $person): static
    {
        if (!$this->getObserverPersons()->contains($person)) {
            $this->getObserverPersons()->add($person);
        }
        return $this;
    }

    public function removeObserverPerson(Person $person): static
    {
        $this->getObserverPersons()->removeElement($person);
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(BCExerciseStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?BCExerciseStatus
    {
        return BCExerciseStatus::tryFrom($this->status);
    }

    public function getResults(): ?string
    {
        return $this->results;
    }

    public function setResults(?string $results): static
    {
        $this->results = $results;
        return $this;
    }

    public function getWhatWentWell(): ?string
    {
        return $this->whatWentWell;
    }

    public function setWhatWentWell(?string $whatWentWell): static
    {
        $this->whatWentWell = $whatWentWell;
        return $this;
    }

    public function getAreasForImprovement(): ?string
    {
        return $this->areasForImprovement;
    }

    public function setAreasForImprovement(?string $areasForImprovement): static
    {
        $this->areasForImprovement = $areasForImprovement;
        return $this;
    }

    public function getFindings(): ?string
    {
        return $this->findings;
    }

    public function setFindings(?string $findings): static
    {
        $this->findings = $findings;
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

    public function getLessonsLearned(): ?string
    {
        return $this->lessonsLearned;
    }

    public function setLessonsLearned(?string $lessonsLearned): static
    {
        $this->lessonsLearned = $lessonsLearned;
        return $this;
    }

    public function getPlanUpdatesRequired(): ?string
    {
        return $this->planUpdatesRequired;
    }

    public function setPlanUpdatesRequired(?string $planUpdatesRequired): static
    {
        $this->planUpdatesRequired = $planUpdatesRequired;
        return $this;
    }

    public function getSuccessCriteria(): ?array
    {
        return $this->successCriteria;
    }

    public function setSuccessCriteria(?array $successCriteria): static
    {
        $this->successCriteria = $successCriteria;
        return $this;
    }

    public function getSuccessRating(): ?int
    {
        return $this->successRating;
    }

    public function setSuccessRating(?int $successRating): static
    {
        $this->successRating = $successRating;
        return $this;
    }

    public function isReportCompleted(): bool
    {
        return $this->reportCompleted;
    }

    public function setReportCompleted(bool $reportCompleted): static
    {
        $this->reportCompleted = $reportCompleted;
        return $this;
    }

    public function getReportDate(): ?DateTimeInterface
    {
        return $this->reportDate;
    }

    public function setReportDate(?DateTimeInterface $reportDate): static
    {
        $this->reportDate = $reportDate;
        return $this;
    }

    /**
     * @return Collection<int, Document>
     */
    public function getDocuments(): Collection
    {
        return $this->documents;
    }

    public function addDocument(Document $document): static
    {
        if (!$this->documents->contains($document)) {
            $this->documents->add($document);
        }
        return $this;
    }

    public function removeDocument(Document $document): static
    {
        $this->documents->removeElement($document);
        return $this;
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

    /**
     * Check if exercise is complete with report
     */
    public function isFullyComplete(): bool
    {
        return $this->status === 'completed' && $this->reportCompleted;
    }

    public function getActualRtoAchieved(): ?string
    {
        return $this->actualRtoAchieved;
    }

    public function setActualRtoAchieved(?string $actualRtoAchieved): static
    {
        $this->actualRtoAchieved = $actualRtoAchieved;
        return $this;
    }

    public function getActualRpoAchieved(): ?string
    {
        return $this->actualRpoAchieved;
    }

    public function setActualRpoAchieved(?string $actualRpoAchieved): static
    {
        $this->actualRpoAchieved = $actualRpoAchieved;
        return $this;
    }

    public function getEvidenceArtifacts(): ?array
    {
        return $this->evidenceArtifacts;
    }

    public function setEvidenceArtifacts(?array $evidenceArtifacts): static
    {
        $this->evidenceArtifacts = $evidenceArtifacts;
        return $this;
    }

    /**
     * Alias for testedPlans — ISO 22301 §8.6 a naming
     *
     * @return Collection<int, BusinessContinuityPlan>
     */
    public function getBcPlansTested(): Collection
    {
        return $this->testedPlans;
    }

    /**
     * Calculate success percentage from success criteria
     */
    public function getSuccessPercentage(): int
    {
        if ($this->successCriteria === null || $this->successCriteria === []) {
            return 0;
        }

        $total = count($this->successCriteria);
        $met = count(array_filter($this->successCriteria, fn($value): bool => $value === true));

        return (int)(($met / $total) * 100);
    }

    /**
     * Get exercise effectiveness score (0-100)
     * Data Reuse: Combines multiple factors
     */
    public function getEffectivenessScore(): int
    {
        $score = 0;

        // Success rating (40%)
        if ($this->successRating) {
            $score += ($this->successRating / 5) * 40;
        }

        // Success criteria met (30%)
        $score += $this->getSuccessPercentage() * 0.3;

        // Report completed (20%)
        if ($this->reportCompleted) {
            $score += 20;
        }

        // Action items documented (10%)
        if (!in_array($this->actionItems, [null, '', '0'], true)) {
            $score += 10;
        }

        return (int)$score;
    }

    /**
     * Get exercise type translation key (i18n).
     *
     * Returns a translation key. Callers must run `|trans({}, 'bc_exercises')`.
     * No live callers in templates/services; kept for backward-compat API.
     */
    public function getExerciseTypeDescription(): string
    {
        return 'bc_exercises.exercise_type.' . ($this->exerciseType ?? 'unknown');
    }

    public function getExerciseLog(): ?Bsi2004ExerciseLog
    {
        return $this->exerciseLog;
    }

    public function setExerciseLog(?Bsi2004ExerciseLog $exerciseLog): static
    {
        // Sync the owning side
        if ($exerciseLog !== null && $exerciseLog->getBcExercise() !== $this) {
            $exerciseLog->setBcExercise($this);
        }
        $this->exerciseLog = $exerciseLog;
        return $this;
    }

    public function hasExerciseLog(): bool
    {
        return $this->exerciseLog !== null;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
