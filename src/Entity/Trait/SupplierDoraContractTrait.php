<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Entity\BusinessProcess;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The contract with an ICT third-party provider as the DORA register of information needs it
 * (templates B_02.01 to B_04.01). One contract per supplier: start and end date are the supplier's own
 * (contractStartDate, contractEndDate); the entity signing and the entity using the service are the organisation
 * itself, so nothing about them is captured here. Kept out of {@see \App\Entity\Supplier} (Gate 25).
 */
trait SupplierDoraContractTrait
{
    /** Type of contractual arrangement (B_02.01.0020); config/dora_roi/allowed_values.csv is the source of all code lists. */
    public const array DORA_ARRANGEMENT_TYPES = [
        'eba_CO:x1',
        'eba_CO:x2',
        'eba_CO:x3',
    ];

    /** Types of ICT services, Annex III of Implementing Regulation (EU) 2024/2956 (B_02.02.0060). */
    public const array DORA_SERVICE_TYPES = [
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
    public const array DORA_TERMINATION_REASONS = [
        'eba_CO:x4',
        'eba_CO:x5',
        'eba_CO:x6',
        'eba_CO:x7',
        'eba_CO:x8',
        'eba_CO:x9',
    ];

    /** Substitutability of the provider (B_07.01.0050). */
    public const array DORA_SUBSTITUTABILITIES = [
        'eba_ZZ:x959',
        'eba_ZZ:x960',
        'eba_ZZ:x961',
        'eba_ZZ:x962',
    ];

    /** Reason for difficult or no substitutability (B_07.01.0060). */
    public const array DORA_SUBSTITUTABILITY_REASONS = [
        'eba_ZZ:x963',
        'eba_ZZ:x964',
        'eba_ZZ:x965',
    ];

    /** Possibility of reintegrating the service (B_07.01.0090). */
    public const array DORA_REINTEGRATIONS = [
        'eba_ZZ:x0',
        'eba_ZZ:x798',
        'eba_ZZ:x966',
        'eba_ZZ:x967',
    ];

    public const array DORA_SENSITIVITIES = ['low', 'medium', 'high'];

    public const array DORA_RELIANCES = ['not_significant', 'low', 'material', 'full'];

    /** Reference number of the contract (B_02.01.0010); the register export reports duplicates. */
    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $doraContractReference = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_ARRANGEMENT_TYPES)]
    private ?string $doraArrangementType = null;

    /** Annual expense or estimated cost of the past year, in the organisation's reporting currency (B_02.01.0050). */
    #[ORM\Column(type: Types::DECIMAL, precision: 20, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $doraAnnualCost = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_SERVICE_TYPES)]
    private ?string $doraServiceType = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_TERMINATION_REASONS)]
    private ?string $doraTerminationReason = null;

    /** Notice period of the financial entity, in calendar days (B_02.02.0100). */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $doraNoticeDaysEntity = null;

    /** Notice period of the provider, in calendar days (B_02.02.0110). */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $doraNoticeDaysProvider = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $doraGoverningLawCountry = null;

    /** Country the services are provided from (B_02.02.0130). */
    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $doraServiceCountry = null;

    /** Does the service involve (temporary) storage of data (B_02.02.0140); null = not answered. */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $doraDataStored = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $doraDataStorageCountry = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $doraDataManagementCountry = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: self::DORA_SENSITIVITIES)]
    private ?string $doraDataSensitivity = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_RELIANCES)]
    private ?string $doraReliance = null;

    /** Substitutability as the register names it (B_07.01.0050); without it the supplier's own easy/medium rating is used where it maps exactly. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_SUBSTITUTABILITIES)]
    private ?string $doraSubstitutability = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_SUBSTITUTABILITY_REASONS)]
    private ?string $doraSubstitutabilityReason = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::DORA_REINTEGRATIONS)]
    private ?string $doraReintegration = null;

    /** Alternative providers identified (B_07.01.0110); null = no assessment performed. */
    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $doraAlternativesIdentified = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $doraAlternatives = null;

    /**
     * Functions (business processes flagged as register functions) this contract supports (B_02.02.0050).
     *
     * @var Collection<int, BusinessProcess>
     */
    #[ORM\ManyToMany(targetEntity: BusinessProcess::class)]
    #[ORM\JoinTable(name: 'supplier_dora_function')]
    private ?Collection $doraSupportedFunctions = null;


    public function getDoraContractReference(): ?string
    {
        return $this->doraContractReference;
    }

    public function setDoraContractReference(?string $v): static
    {
        $this->doraContractReference = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraArrangementType(): ?string
    {
        return $this->doraArrangementType;
    }

    public function setDoraArrangementType(?string $v): static
    {
        $this->doraArrangementType = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraAnnualCost(): ?string
    {
        return $this->doraAnnualCost;
    }

    public function setDoraAnnualCost(?string $v): static
    {
        $this->doraAnnualCost = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraServiceType(): ?string
    {
        return $this->doraServiceType;
    }

    public function setDoraServiceType(?string $v): static
    {
        $this->doraServiceType = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraTerminationReason(): ?string
    {
        return $this->doraTerminationReason;
    }

    public function setDoraTerminationReason(?string $v): static
    {
        $this->doraTerminationReason = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraNoticeDaysEntity(): ?int
    {
        return $this->doraNoticeDaysEntity;
    }

    public function setDoraNoticeDaysEntity(?int $v): static
    {
        $this->doraNoticeDaysEntity = $v;

        return $this;
    }

    public function getDoraNoticeDaysProvider(): ?int
    {
        return $this->doraNoticeDaysProvider;
    }

    public function setDoraNoticeDaysProvider(?int $v): static
    {
        $this->doraNoticeDaysProvider = $v;

        return $this;
    }

    public function getDoraGoverningLawCountry(): ?string
    {
        return $this->doraGoverningLawCountry;
    }

    public function setDoraGoverningLawCountry(?string $v): static
    {
        $this->doraGoverningLawCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraServiceCountry(): ?string
    {
        return $this->doraServiceCountry;
    }

    public function setDoraServiceCountry(?string $v): static
    {
        $this->doraServiceCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraDataStored(): ?bool
    {
        return $this->doraDataStored;
    }

    public function setDoraDataStored(?bool $v): static
    {
        $this->doraDataStored = $v;

        return $this;
    }

    public function getDoraDataStorageCountry(): ?string
    {
        return $this->doraDataStorageCountry;
    }

    public function setDoraDataStorageCountry(?string $v): static
    {
        $this->doraDataStorageCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraDataManagementCountry(): ?string
    {
        return $this->doraDataManagementCountry;
    }

    public function setDoraDataManagementCountry(?string $v): static
    {
        $this->doraDataManagementCountry = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraDataSensitivity(): ?string
    {
        return $this->doraDataSensitivity;
    }

    public function setDoraDataSensitivity(?string $v): static
    {
        $this->doraDataSensitivity = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraReliance(): ?string
    {
        return $this->doraReliance;
    }

    public function setDoraReliance(?string $v): static
    {
        $this->doraReliance = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraSubstitutability(): ?string
    {
        return $this->doraSubstitutability;
    }

    public function setDoraSubstitutability(?string $v): static
    {
        $this->doraSubstitutability = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraSubstitutabilityReason(): ?string
    {
        return $this->doraSubstitutabilityReason;
    }

    public function setDoraSubstitutabilityReason(?string $v): static
    {
        $this->doraSubstitutabilityReason = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraReintegration(): ?string
    {
        return $this->doraReintegration;
    }

    public function setDoraReintegration(?string $v): static
    {
        $this->doraReintegration = $v === '' ? null : $v;

        return $this;
    }

    public function getDoraAlternativesIdentified(): ?bool
    {
        return $this->doraAlternativesIdentified;
    }

    public function setDoraAlternativesIdentified(?bool $v): static
    {
        $this->doraAlternativesIdentified = $v;

        return $this;
    }

    public function getDoraAlternatives(): ?string
    {
        return $this->doraAlternatives;
    }

    public function setDoraAlternatives(?string $v): static
    {
        $this->doraAlternatives = $v === '' ? null : $v;

        return $this;
    }

    /** @return Collection<int, BusinessProcess> */
    public function getDoraSupportedFunctions(): Collection
    {
        // Lazy, so the Supplier constructor stays untouched; null (not uninitialised) until first use, as the audit logger reads every property.
        return $this->doraSupportedFunctions ??= new ArrayCollection();
    }

    public function addDoraSupportedFunction(BusinessProcess $process): static
    {
        if (!$this->getDoraSupportedFunctions()->contains($process)) {
            $this->getDoraSupportedFunctions()->add($process);
        }

        return $this;
    }

    public function removeDoraSupportedFunction(BusinessProcess $process): static
    {
        $this->getDoraSupportedFunctions()->removeElement($process);

        return $this;
    }
}
