<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SupplierDoraContractRepository;
use App\Util\ImmutableDate;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One contract with an ICT third-party provider as the DORA register of information needs it
 * (templates B_02.01 to B_04.01 and the assessment B_07.01). The contract is the key of those templates, so a provider
 * with several contracts has several rows here. The entity signing and the entity using the service are the
 * organisation itself, so nothing about them is captured.
 */
#[ORM\Entity(repositoryClass: SupplierDoraContractRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'supplier_dora_contract')]
class SupplierDoraContract
{
    /** Type of contractual arrangement (B_02.01.0020); config/dora_roi/allowed_values.csv is the source of all code lists. */
    public const array ARRANGEMENT_TYPES = [
        'eba_CO:x1',
        'eba_CO:x2',
        'eba_CO:x3',
    ];

    /** Types of ICT services, Annex III of Implementing Regulation (EU) 2024/2956 (B_02.02.0060). */
    public const array SERVICE_TYPES = [
        'eba_TA:S01',
        'eba_TA:S02',
        'eba_TA:S03',
        'eba_TA:S04',
        'eba_TA:S05',
        'eba_TA:S06',
        'eba_TA:S07',
        'eba_TA:S08',
        'eba_TA:S09',
        'eba_TA:S10',
        'eba_TA:S11',
        'eba_TA:S12',
        'eba_TA:S13',
        'eba_TA:S14',
        'eba_TA:S15',
        'eba_TA:S16',
        'eba_TA:S17',
        'eba_TA:S18',
        'eba_TA:S19',
    ];

    /** Reason for termination or ending (B_02.02.0090). */
    public const array TERMINATION_REASONS = [
        'eba_CO:x4',
        'eba_CO:x5',
        'eba_CO:x6',
        'eba_CO:x7',
        'eba_CO:x8',
        'eba_CO:x9',
    ];

    /** Substitutability of the provider (B_07.01.0050). */
    public const array SUBSTITUTABILITIES = [
        'eba_ZZ:x959',
        'eba_ZZ:x960',
        'eba_ZZ:x961',
        'eba_ZZ:x962',
    ];

    /** Reason for difficult or no substitutability (B_07.01.0060). */
    public const array SUBSTITUTABILITY_REASONS = [
        'eba_ZZ:x963',
        'eba_ZZ:x964',
        'eba_ZZ:x965',
    ];

    /** Possibility of reintegrating the service (B_07.01.0090). */
    public const array REINTEGRATIONS = [
        'eba_ZZ:x0',
        'eba_ZZ:x798',
        'eba_ZZ:x966',
        'eba_ZZ:x967',
    ];

    public const array SENSITIVITIES = ['low', 'medium', 'high'];

    public const array RELIANCES = ['not_significant', 'low', 'material', 'full'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Always the supplier's organisation (set with the supplier), so the organisation backup and restore carry the row. */
    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class, inversedBy: 'doraContracts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Supplier $supplier = null;

    /** Start of this contract (B_02.02.0070). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $startDate = null;

    /** End of this contract (B_02.02.0080); empty = indefinite. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $endDate = null;

    /** Reference number of the contract (B_02.01.0010); the register export reports duplicates. */
    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $reference = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::ARRANGEMENT_TYPES)]
    private ?string $arrangementType = null;

    /** Annual expense or estimated cost of the past year, in the organisation's reporting currency (B_02.01.0050). */
    #[ORM\Column(type: Types::DECIMAL, precision: 20, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $annualCost = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::SERVICE_TYPES)]
    private ?string $serviceType = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::TERMINATION_REASONS)]
    private ?string $terminationReason = null;

    /** Notice period of the financial entity, in calendar days (B_02.02.0100). */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $noticeDaysEntity = null;

    /** Notice period of the provider, in calendar days (B_02.02.0110). */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $noticeDaysProvider = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $governingLawCountry = null;

    /** Country the services are provided from (B_02.02.0130). */
    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $serviceCountry = null;

    /** Does the service involve (temporary) storage of data (B_02.02.0140); null = not answered. */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $dataStored = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $dataStorageCountry = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $dataManagementCountry = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: self::SENSITIVITIES)]
    private ?string $dataSensitivity = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::RELIANCES)]
    private ?string $reliance = null;

    /** Substitutability as the register names it (B_07.01.0050); without it the supplier's own easy/medium rating is used where it maps exactly. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::SUBSTITUTABILITIES)]
    private ?string $substitutability = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::SUBSTITUTABILITY_REASONS)]
    private ?string $substitutabilityReason = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::REINTEGRATIONS)]
    private ?string $reintegration = null;

    /** Alternative providers identified (B_07.01.0110); null = no assessment performed. */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $alternativesIdentified = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $alternatives = null;

    /**
     * Functions (business processes flagged as register functions) this contract supports (B_02.02.0050).
     *
     * @var Collection<int, BusinessProcess>
     */
    #[ORM\ManyToMany(targetEntity: BusinessProcess::class)]
    #[ORM\JoinTable(name: 'supplier_dora_contract_function')]
    private ?Collection $supportedFunctions = null;


    public function getId(): ?int
    {
        return $this->id;
    }

    /** A new supplier may get its organisation after the contract rows were added to it. */
    #[ORM\PrePersist]
    public function takeTenantFromSupplier(): void
    {
        $this->tenant ??= $this->supplier?->getTenant();
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function getSupplier(): ?Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(?Supplier $supplier): static
    {
        $this->supplier = $supplier;
        $this->tenant = $supplier?->getTenant();

        return $this;
    }

    public function getStartDate(): ?DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(?DateTimeInterface $startDate): static
    {
        $this->startDate = ImmutableDate::of($startDate);

        return $this;
    }

    public function getEndDate(): ?DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?DateTimeInterface $endDate): static
    {
        $this->endDate = ImmutableDate::of($endDate);

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $v): static
    {
        $this->reference = $v === '' ? null : $v;

        return $this;
    }

    public function getArrangementType(): ?string
    {
        return $this->arrangementType;
    }

    public function setArrangementType(?string $v): static
    {
        $this->arrangementType = $v === '' ? null : $v;

        return $this;
    }

    public function getAnnualCost(): ?string
    {
        return $this->annualCost;
    }

    public function setAnnualCost(?string $v): static
    {
        $this->annualCost = $v === '' ? null : $v;

        return $this;
    }

    public function getServiceType(): ?string
    {
        return $this->serviceType;
    }

    public function setServiceType(?string $v): static
    {
        $this->serviceType = $v === '' ? null : $v;

        return $this;
    }

    public function getTerminationReason(): ?string
    {
        return $this->terminationReason;
    }

    public function setTerminationReason(?string $v): static
    {
        $this->terminationReason = $v === '' ? null : $v;

        return $this;
    }

    public function getNoticeDaysEntity(): ?int
    {
        return $this->noticeDaysEntity;
    }

    public function setNoticeDaysEntity(?int $v): static
    {
        $this->noticeDaysEntity = $v;

        return $this;
    }

    public function getNoticeDaysProvider(): ?int
    {
        return $this->noticeDaysProvider;
    }

    public function setNoticeDaysProvider(?int $v): static
    {
        $this->noticeDaysProvider = $v;

        return $this;
    }

    public function getGoverningLawCountry(): ?string
    {
        return $this->governingLawCountry;
    }

    public function setGoverningLawCountry(?string $v): static
    {
        $this->governingLawCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getServiceCountry(): ?string
    {
        return $this->serviceCountry;
    }

    public function setServiceCountry(?string $v): static
    {
        $this->serviceCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDataStored(): ?bool
    {
        return $this->dataStored;
    }

    public function setDataStored(?bool $v): static
    {
        $this->dataStored = $v;

        return $this;
    }

    public function getDataStorageCountry(): ?string
    {
        return $this->dataStorageCountry;
    }

    public function setDataStorageCountry(?string $v): static
    {
        $this->dataStorageCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDataManagementCountry(): ?string
    {
        return $this->dataManagementCountry;
    }

    public function setDataManagementCountry(?string $v): static
    {
        $this->dataManagementCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDataSensitivity(): ?string
    {
        return $this->dataSensitivity;
    }

    public function setDataSensitivity(?string $v): static
    {
        $this->dataSensitivity = $v === '' ? null : $v;

        return $this;
    }

    public function getReliance(): ?string
    {
        return $this->reliance;
    }

    public function setReliance(?string $v): static
    {
        $this->reliance = $v === '' ? null : $v;

        return $this;
    }

    public function getSubstitutability(): ?string
    {
        return $this->substitutability;
    }

    public function setSubstitutability(?string $v): static
    {
        $this->substitutability = $v === '' ? null : $v;

        return $this;
    }

    public function getSubstitutabilityReason(): ?string
    {
        return $this->substitutabilityReason;
    }

    public function setSubstitutabilityReason(?string $v): static
    {
        $this->substitutabilityReason = $v === '' ? null : $v;

        return $this;
    }

    public function getReintegration(): ?string
    {
        return $this->reintegration;
    }

    public function setReintegration(?string $v): static
    {
        $this->reintegration = $v === '' ? null : $v;

        return $this;
    }

    public function getAlternativesIdentified(): ?bool
    {
        return $this->alternativesIdentified;
    }

    public function setAlternativesIdentified(?bool $v): static
    {
        $this->alternativesIdentified = $v;

        return $this;
    }

    public function getAlternatives(): ?string
    {
        return $this->alternatives;
    }

    public function setAlternatives(?string $v): static
    {
        $this->alternatives = $v === '' ? null : $v;

        return $this;
    }

    /** @return Collection<int, BusinessProcess> */
    public function getSupportedFunctions(): Collection
    {
        // Lazy, so the Supplier constructor stays untouched; null (not uninitialised) until first use, as the audit logger reads every property.
        return $this->supportedFunctions ??= new ArrayCollection();
    }

    public function addSupportedFunction(BusinessProcess $process): static
    {
        if (!$this->getSupportedFunctions()->contains($process)) {
            $this->getSupportedFunctions()->add($process);
        }

        return $this;
    }

    public function removeSupportedFunction(BusinessProcess $process): static
    {
        $this->getSupportedFunctions()->removeElement($process);

        return $this;
    }
}
