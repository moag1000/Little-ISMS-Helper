<?php

declare(strict_types=1);

namespace App\Entity\Authority;

use App\Entity\Tenant;
use App\Entity\Trait\VersionedTrait;
use App\Entity\User;
use App\Repository\Authority\Nis2RegistrationProfileRepository;
use App\Service\Nis2\Nis2Applicability;
use App\Service\Nis2\Nis2ApplicabilityAssessor;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * NIS-2 BSI-Portal Registrierungsprofil
 *
 * Stores the mandatory data set for yearly BSI-Portal re-registration
 * under NIS-2 (§ 33 BSIG). One profile per tenant; updated annually.
 *
 * The BSI Meldung-Portal (active since 2026-01) requires operators of
 * essential and important facilities to register and re-register yearly.
 * This entity collects all Pflichtfelder and can export a BSI-Portal-spec
 * JSON via Nis2BsiRegistrationService::exportToJson().
 *
 * Module gate: nis2_dora
 * ISO 27001: Clause 6.1 — information security objectives + planning
 * NIS-2: Art. 27 — registration obligations
 */
#[ORM\Entity(repositoryClass: Nis2RegistrationProfileRepository::class)]
#[ORM\Table(name: 'nis2_registration_profile')]
#[ORM\UniqueConstraint(name: 'uniq_nis2_profile_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_nis2_profile_next_due_at', columns: ['next_due_at'])]
#[ORM\HasLifecycleCallbacks]
class Nis2RegistrationProfile
{
    use VersionedTrait;

    /** ENISA NIS-2 entity categories */
    public const string CATEGORY_ESSENTIAL = 'essential';
    public const string CATEGORY_IMPORTANT = 'important';

    public const array VALID_CATEGORIES = [
        self::CATEGORY_ESSENTIAL,
        self::CATEGORY_IMPORTANT,
    ];

    /** Equal to Tenant::NIS2_NOT_REGULATED: below the thresholds, no registration. */
    public const string CATEGORY_NOT_REGULATED = 'not_regulated';

    /** What the profile can set on the organisation. */
    public const array CLASSIFICATIONS = [
        self::CATEGORY_ESSENTIAL,
        self::CATEGORY_IMPORTANT,
        self::CATEGORY_NOT_REGULATED,
    ];

    /** ENISA NIS-2 sector taxonomy (Annex I + II) */
    public const string SECTOR_ENERGY = 'energy';
    public const string SECTOR_TRANSPORT = 'transport';
    public const string SECTOR_BANKING = 'banking';
    public const string SECTOR_FINANCIAL_MARKET = 'financial_market';
    public const string SECTOR_HEALTH = 'health';
    public const string SECTOR_DRINKING_WATER = 'drinking_water';
    public const string SECTOR_WASTE_WATER = 'waste_water';
    public const string SECTOR_DIGITAL_INFRASTRUCTURE = 'digital_infrastructure';
    public const string SECTOR_ICT_SERVICE_MANAGEMENT = 'ict_service_management';
    public const string SECTOR_PUBLIC_ADMINISTRATION = 'public_administration';
    public const string SECTOR_SPACE = 'space';
    public const string SECTOR_POSTAL_COURIER = 'postal_courier';
    public const string SECTOR_WASTE_MANAGEMENT = 'waste_management';
    public const string SECTOR_CHEMICALS = 'chemicals';
    public const string SECTOR_FOOD = 'food';
    public const string SECTOR_MANUFACTURING = 'manufacturing';
    public const string SECTOR_DIGITAL_PROVIDERS = 'digital_providers';
    public const string SECTOR_RESEARCH = 'research';
    public const string SECTOR_OTHER = 'other';

    public const array VALID_SECTORS = [
        self::SECTOR_ENERGY,
        self::SECTOR_TRANSPORT,
        self::SECTOR_BANKING,
        self::SECTOR_FINANCIAL_MARKET,
        self::SECTOR_HEALTH,
        self::SECTOR_DRINKING_WATER,
        self::SECTOR_WASTE_WATER,
        self::SECTOR_DIGITAL_INFRASTRUCTURE,
        self::SECTOR_ICT_SERVICE_MANAGEMENT,
        self::SECTOR_PUBLIC_ADMINISTRATION,
        self::SECTOR_SPACE,
        self::SECTOR_POSTAL_COURIER,
        self::SECTOR_WASTE_MANAGEMENT,
        self::SECTOR_CHEMICALS,
        self::SECTOR_FOOD,
        self::SECTOR_MANUFACTURING,
        self::SECTOR_DIGITAL_PROVIDERS,
        self::SECTOR_RESEARCH,
        self::SECTOR_OTHER,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $organizationLegalName = '';

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $organizationLegalForm = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $commercialRegisterCity = '';

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $commercialRegisterNumber = '';

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $vatId = null;

    /** @var array<int, string> NACE codes e.g. ["J62.01", "J62.02"] */
    #[ORM\Column(type: Types::JSON)]
    private array $naceCodes = [];

    #[ORM\Column(type: Types::STRING, length: 100)]
    #[Assert\Choice(choices: [
        'energy', 'transport', 'banking', 'financial_market', 'health', 'drinking_water', 'waste_water',
        'digital_infrastructure', 'ict_service_management', 'public_administration', 'space', 'postal_courier',
        'waste_management', 'chemicals', 'food', 'manufacturing', 'digital_providers', 'research', 'other',
    ])]
    private string $nis2Sector = '';

    #[ORM\Column(type: Types::STRING, length: 20)]
    #[Assert\Choice(choices: ['essential', 'important', 'not_regulated'])]
    private string $nis2EntityCategory = self::CATEGORY_IMPORTANT;

    #[ORM\Column(type: Types::INTEGER)]
    private int $affectedHeadcount = 0;

    #[ORM\Column(type: Types::DECIMAL, precision: 15, scale: 2, nullable: true)]
    private ?string $affectedAnnualTurnoverEur = null;

    /** Annual balance sheet total (EUR): with turnover the second money limb of BSIG § 28 (1) 4 and (2) 3. */
    #[ORM\Column(type: Types::DECIMAL, precision: 15, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $affectedBalanceSheetEur = null;

    /** Entity type of BSIG Anlage 1/2 (see Nis2ApplicabilityAssessor::TYPES) or "none"; null = not yet checked. */
    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Assert\Choice(callback: [Nis2ApplicabilityAssessor::class, 'typeCodes'])]
    private ?string $nis2EntityType = null;

    /** Operates a critical facility (BSIG § 28 (1) 1): essential whatever the size. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $operatesCriticalFacility = false;

    #[ORM\Column(type: Types::TEXT)]
    private string $ictDependencyDescription = '';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'incident_reporting_contact_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?User $incidentReportingContact = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'security_responsible_contact_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?User $securityResponsibleContact = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'backup_security_contact_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?User $backupSecurityContact = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[\App\Attribute\ApiReadOnlyEvidence('report action (NIS-2 Art. 27, S26)')]
    private ?DateTimeImmutable $lastReportedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $nextDueAt;

    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    private ?string $portalConfirmationNumber = null;

    /**
     * NIS-2 Art. 3 (4) / BSIG § 33 (3): changes to the reported data are
     * reported within two weeks. Fingerprint of the data as last reported, and
     * when it first differed from it (null = nothing unreported).
     */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    #[\App\Attribute\ApiReadOnlyEvidence('report action (NIS-2 Art. 27, S26)')]
    private ?string $reportedFingerprint = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $unreportedChangeAt = null;

    /** Fingerprint as loaded from the database (not mapped): the baseline of {@see noteChange()} at flush. */
    private ?string $loadedFingerprint = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /** A new profile is due at once: an in-scope entity registers within three months (BSIG § 33 (1)). */
    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->nextDueAt = $this->createdAt;
    }

    /**
     * A profile for the organisation. A registration recorded on the
     * organisation already (Tenant.nis2RegisteredAt) counts as the last
     * report; the next confirmation is due a year later.
     */
    public static function forTenant(Tenant $tenant): self
    {
        $profile = (new self())->setTenant($tenant);
        $registered = $tenant->getNis2RegisteredAt();
        if ($registered !== null) {
            $profile->setLastReportedAt($registered);
            $profile->setNextDueAt($registered->modify('+1 year'));
        }

        return $profile;
    }

    #[ORM\PostLoad]
    public function rememberLoadedData(): void
    {
        $this->loadedFingerprint = $this->fingerprint();
    }

    /**
     * Every write path — the form, import, restore, REST, MCP — notes a change
     * of the reported data (NIS-2 Art. 3 (4)) here, not only the controller.
     * PreFlush runs before the change set is computed, so the dates are stored.
     */
    #[ORM\PreFlush]
    public function noteChangeOnFlush(): void
    {
        $this->noteChange($this->loadedFingerprint ?? $this->fingerprint());
        $this->loadedFingerprint = $this->fingerprint();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTenant(): Tenant
    {
        return $this->tenant;
    }

    public function setTenant(Tenant $tenant): static
    {
        $this->tenant = $tenant;
        return $this;
    }

    public function getOrganizationLegalName(): string
    {
        return $this->organizationLegalName;
    }

    public function setOrganizationLegalName(string $organizationLegalName): static
    {
        $this->organizationLegalName = $organizationLegalName;
        return $this;
    }

    public function getOrganizationLegalForm(): string
    {
        return $this->organizationLegalForm;
    }

    public function setOrganizationLegalForm(string $organizationLegalForm): static
    {
        $this->organizationLegalForm = $organizationLegalForm;
        return $this;
    }

    public function getCommercialRegisterCity(): string
    {
        return $this->commercialRegisterCity;
    }

    public function setCommercialRegisterCity(string $commercialRegisterCity): static
    {
        $this->commercialRegisterCity = $commercialRegisterCity;
        return $this;
    }

    public function getCommercialRegisterNumber(): string
    {
        return $this->commercialRegisterNumber;
    }

    public function setCommercialRegisterNumber(string $commercialRegisterNumber): static
    {
        $this->commercialRegisterNumber = $commercialRegisterNumber;
        return $this;
    }

    public function getVatId(): ?string
    {
        return $this->vatId;
    }

    public function setVatId(?string $vatId): static
    {
        $this->vatId = $vatId;
        return $this;
    }

    /** @return array<int, string> */
    public function getNaceCodes(): array
    {
        return $this->naceCodes;
    }

    /** @param array<int, string> $naceCodes */
    public function setNaceCodes(array $naceCodes): static
    {
        $this->naceCodes = $naceCodes;
        return $this;
    }

    public function getNis2Sector(): string
    {
        return $this->nis2Sector;
    }

    /** The sector is the organisation's: it is written to the tenant as well. */
    public function setNis2Sector(string $nis2Sector): static
    {
        $this->nis2Sector = $nis2Sector;
        if (isset($this->tenant) && $nis2Sector !== '') {
            $this->tenant->setNis2Sector($nis2Sector);
        }

        return $this;
    }

    /**
     * The NIS-2 classification lives on the organisation
     * (Tenant.nis2Classification): essential, important or not regulated.
     * The profile shows and edits that one value; its own column is only the
     * fallback while the organisation has none.
     */
    public function getNis2EntityCategory(): string
    {
        $classification = isset($this->tenant) ? $this->tenant->getNis2Classification() : null;

        return in_array($classification, self::CLASSIFICATIONS, true) ? $classification : $this->nis2EntityCategory;
    }

    public function setNis2EntityCategory(string $nis2EntityCategory): static
    {
        if (in_array($nis2EntityCategory, self::VALID_CATEGORIES, true)) {
            $this->nis2EntityCategory = $nis2EntityCategory;
        }
        if (isset($this->tenant) && in_array($nis2EntityCategory, self::CLASSIFICATIONS, true)) {
            $this->tenant->setNis2Classification($nis2EntityCategory);
        }

        return $this;
    }

    /** Whether the organisation is classified as not regulated (no registration duty). */
    public function isNotRegulated(): bool
    {
        return $this->getNis2EntityCategory() === self::CATEGORY_NOT_REGULATED;
    }

    public function getAffectedHeadcount(): int
    {
        return $this->affectedHeadcount;
    }

    public function setAffectedHeadcount(int $affectedHeadcount): static
    {
        $this->affectedHeadcount = $affectedHeadcount;
        return $this;
    }

    public function getAffectedAnnualTurnoverEur(): ?string
    {
        return $this->affectedAnnualTurnoverEur;
    }

    public function setAffectedAnnualTurnoverEur(?string $affectedAnnualTurnoverEur): static
    {
        $this->affectedAnnualTurnoverEur = $affectedAnnualTurnoverEur;
        return $this;
    }

    public function getAffectedBalanceSheetEur(): ?string
    {
        return $this->affectedBalanceSheetEur;
    }

    public function setAffectedBalanceSheetEur(?string $affectedBalanceSheetEur): static
    {
        $this->affectedBalanceSheetEur = $affectedBalanceSheetEur;
        return $this;
    }

    public function getNis2EntityType(): ?string
    {
        return $this->nis2EntityType;
    }

    /** The entity type fixes the sector of the registration (data once): a type sets its sector. */
    public function setNis2EntityType(?string $nis2EntityType): static
    {
        $this->nis2EntityType = $nis2EntityType === '' ? null : $nis2EntityType;
        $sector = Nis2ApplicabilityAssessor::sectorOf($this->nis2EntityType);
        if ($sector !== null) {
            $this->setNis2Sector($sector);
        }

        return $this;
    }

    public function operatesCriticalFacility(): bool
    {
        return $this->operatesCriticalFacility;
    }

    public function setOperatesCriticalFacility(bool $operatesCriticalFacility): static
    {
        $this->operatesCriticalFacility = $operatesCriticalFacility;
        return $this;
    }

    /** The reasoned proposal for the category; the person confirms it in the form. */
    public function applicability(Nis2ApplicabilityAssessor $assessor): Nis2Applicability
    {
        return $assessor->assess(
            $this->nis2EntityType,
            $this->affectedHeadcount > 0 ? $this->affectedHeadcount : null,
            $this->affectedAnnualTurnoverEur !== null ? (float) $this->affectedAnnualTurnoverEur : null,
            $this->affectedBalanceSheetEur !== null ? (float) $this->affectedBalanceSheetEur : null,
            $this->operatesCriticalFacility,
        );
    }

    public function getIctDependencyDescription(): string
    {
        return $this->ictDependencyDescription;
    }

    public function setIctDependencyDescription(string $ictDependencyDescription): static
    {
        $this->ictDependencyDescription = $ictDependencyDescription;
        return $this;
    }

    public function getIncidentReportingContact(): ?User
    {
        return $this->incidentReportingContact;
    }

    public function setIncidentReportingContact(?User $incidentReportingContact): static
    {
        $this->incidentReportingContact = $incidentReportingContact;
        return $this;
    }

    public function getSecurityResponsibleContact(): ?User
    {
        return $this->securityResponsibleContact;
    }

    public function setSecurityResponsibleContact(?User $securityResponsibleContact): static
    {
        $this->securityResponsibleContact = $securityResponsibleContact;
        return $this;
    }

    public function getBackupSecurityContact(): ?User
    {
        return $this->backupSecurityContact;
    }

    public function setBackupSecurityContact(?User $backupSecurityContact): static
    {
        $this->backupSecurityContact = $backupSecurityContact;
        return $this;
    }

    public function getLastReportedAt(): ?DateTimeImmutable
    {
        return $this->lastReportedAt;
    }

    public function setLastReportedAt(?DateTimeImmutable $lastReportedAt): static
    {
        $this->lastReportedAt = $lastReportedAt;
        return $this;
    }

    public function getNextDueAt(): DateTimeImmutable
    {
        return $this->nextDueAt;
    }

    public function setNextDueAt(DateTimeImmutable $nextDueAt): static
    {
        $this->nextDueAt = $nextDueAt;
        return $this;
    }

    public function getPortalConfirmationNumber(): ?string
    {
        return $this->portalConfirmationNumber;
    }

    public function setPortalConfirmationNumber(?string $portalConfirmationNumber): static
    {
        $this->portalConfirmationNumber = $portalConfirmationNumber;
        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** Days the organisation has to report a change of its registration data (NIS-2 Art. 3 (4)). */
    public const int CHANGE_REPORT_DAYS = 14;

    /**
     * The data the authority holds: organisation, classification, contacts.
     * A different fingerprint after the last report is a change to report.
     */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([
            $this->organizationLegalName, $this->organizationLegalForm, $this->commercialRegisterCity,
            $this->commercialRegisterNumber, $this->vatId, array_values($this->naceCodes), $this->nis2Sector,
            $this->nis2EntityCategory, $this->affectedHeadcount, $this->affectedAnnualTurnoverEur,
            $this->ictDependencyDescription, $this->incidentReportingContact?->getId(),
            $this->securityResponsibleContact?->getId(), $this->backupSecurityContact?->getId(),
        ]));
    }

    /**
     * After an edit: notes the first change against the reported data (the
     * two weeks run from it), or clears it when the data is back as reported.
     * Only once something was reported; `$before` is the fingerprint before the
     * edit, the baseline for profiles reported before fingerprints existed.
     */
    public function noteChange(string $before, ?DateTimeImmutable $now = null): void
    {
        if ($this->lastReportedAt === null) {
            return;
        }
        $this->reportedFingerprint ??= $before;
        if ($this->fingerprint() === $this->reportedFingerprint) {
            $this->unreportedChangeAt = null;
        } else {
            $this->unreportedChangeAt ??= $now ?? new DateTimeImmutable();
        }
    }

    /** The data now in the profile is what the authority holds. */
    public function markDataReported(): void
    {
        $this->reportedFingerprint = $this->fingerprint();
        $this->unreportedChangeAt = null;
    }

    public function getUnreportedChangeAt(): ?DateTimeImmutable
    {
        return $this->unreportedChangeAt;
    }

    public function getChangeReportDueAt(): ?DateTimeImmutable
    {
        return $this->unreportedChangeAt?->modify(sprintf('+%d days', self::CHANGE_REPORT_DAYS));
    }

    /** The next report: the yearly confirmation, or earlier a change to report. */
    public function getEffectiveDueAt(): DateTimeImmutable
    {
        $change = $this->getChangeReportDueAt();

        return $change !== null && $change < $this->nextDueAt ? $change : $this->nextDueAt;
    }

    /**
     * Returns true if the next report is overdue.
     */
    public function isOverdue(): bool
    {
        return $this->getEffectiveDueAt() < new DateTimeImmutable();
    }

    /**
     * Returns true if the next report is due within the given number of days.
     */
    public function isDueSoon(int $days = 30): bool
    {
        $threshold = new DateTimeImmutable(sprintf('+%d days', $days));
        return $this->getEffectiveDueAt() <= $threshold && !$this->isOverdue();
    }
}
