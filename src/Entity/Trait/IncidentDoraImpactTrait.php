<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Attribute\{ManagerOrResponsibleField, ModuleField};
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Facts the DORA major-incident suggestion reads
 * ({@see \App\Service\Incident\DoraMajorIncidentSuggester}, Delegated
 * Regulation (EU) 2024/1772 Art. 6 and 9; article per field below). Every
 * field is optional: empty means "not recorded", which the suggestion shows
 * as "nicht bewertbar", never as "no". They only inform a suggestion; the
 * classification itself stays with an authorised person.
 */
trait IncidentDoraImpactTrait
{
    /** Art. 9(1)(a): share in percent (0-100) of all clients or counterparts, or of the daily average of transactions. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\Range(min: 0, max: 100)]
    private ?string $clientsSharePercent = null;

    /** Art. 9(1)(c): share in percent (0-100) of all clients or counterparts, or of the daily average of transactions. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\Range(min: 0, max: 100)]
    private ?string $counterpartsSharePercent = null;

    /** Art. 9(1)(d): share in percent (0-100) of all clients or counterparts, or of the daily average of transactions. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\Range(min: 0, max: 100)]
    private ?string $transactionsCountSharePercent = null;

    /** Art. 9(1)(e): share in percent (0-100) of all clients or counterparts, or of the daily average of transactions. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\Range(min: 0, max: 100)]
    private ?string $transactionsValueSharePercent = null;

    /** Art. 6: yes / no; null = not recorded. */
    #[ORM\Column(nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    private ?bool $criticalFunctionsAffected = null;

    /** Art. 9(5)(b): yes / no; null = not recorded. */
    #[ORM\Column(nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    private ?bool $unauthorisedAccessSucceeded = null;

    /** Art. 9(1)(f): yes / no; null = not recorded. */
    #[ORM\Column(nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    private ?bool $relevantClientsAffected = null;

    /** Art. 9(2): yes / no; null = not recorded. */
    #[ORM\Column(nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    private ?bool $publicOrClientReaction = null;

    /** Art. 9(3)(b): whole number; null = not recorded. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\PositiveOrZero]
    private ?int $serviceDowntimeMinutes = null;

    /** Art. 9(4): whole number; null = not recorded. */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['incident:read', 'incident:write']), ModuleField('nis2_dora'), ManagerOrResponsibleField('input to the major-incident suggestion (CDR 2024/1772 Art. 9)')]
    #[Assert\PositiveOrZero]
    private ?int $memberStatesAffected = null;

    public function getClientsSharePercent(): ?string
    {
        return $this->clientsSharePercent;
    }

    public function setClientsSharePercent(?string $clientsSharePercent): static
    {
        $this->clientsSharePercent = $clientsSharePercent;
        return $this;
    }

    public function getCounterpartsSharePercent(): ?string
    {
        return $this->counterpartsSharePercent;
    }

    public function setCounterpartsSharePercent(?string $counterpartsSharePercent): static
    {
        $this->counterpartsSharePercent = $counterpartsSharePercent;
        return $this;
    }

    public function getTransactionsCountSharePercent(): ?string
    {
        return $this->transactionsCountSharePercent;
    }

    public function setTransactionsCountSharePercent(?string $transactionsCountSharePercent): static
    {
        $this->transactionsCountSharePercent = $transactionsCountSharePercent;
        return $this;
    }

    public function getTransactionsValueSharePercent(): ?string
    {
        return $this->transactionsValueSharePercent;
    }

    public function setTransactionsValueSharePercent(?string $transactionsValueSharePercent): static
    {
        $this->transactionsValueSharePercent = $transactionsValueSharePercent;
        return $this;
    }

    public function isCriticalFunctionsAffected(): ?bool
    {
        return $this->criticalFunctionsAffected;
    }

    public function setCriticalFunctionsAffected(?bool $criticalFunctionsAffected): static
    {
        $this->criticalFunctionsAffected = $criticalFunctionsAffected;
        return $this;
    }

    public function isUnauthorisedAccessSucceeded(): ?bool
    {
        return $this->unauthorisedAccessSucceeded;
    }

    public function setUnauthorisedAccessSucceeded(?bool $unauthorisedAccessSucceeded): static
    {
        $this->unauthorisedAccessSucceeded = $unauthorisedAccessSucceeded;
        return $this;
    }

    public function isRelevantClientsAffected(): ?bool
    {
        return $this->relevantClientsAffected;
    }

    public function setRelevantClientsAffected(?bool $relevantClientsAffected): static
    {
        $this->relevantClientsAffected = $relevantClientsAffected;
        return $this;
    }

    public function isPublicOrClientReaction(): ?bool
    {
        return $this->publicOrClientReaction;
    }

    public function setPublicOrClientReaction(?bool $publicOrClientReaction): static
    {
        $this->publicOrClientReaction = $publicOrClientReaction;
        return $this;
    }

    public function getServiceDowntimeMinutes(): ?int
    {
        return $this->serviceDowntimeMinutes;
    }

    public function setServiceDowntimeMinutes(?int $serviceDowntimeMinutes): static
    {
        $this->serviceDowntimeMinutes = $serviceDowntimeMinutes;
        return $this;
    }

    public function getMemberStatesAffected(): ?int
    {
        return $this->memberStatesAffected;
    }

    public function setMemberStatesAffected(?int $memberStatesAffected): static
    {
        $this->memberStatesAffected = $memberStatesAffected;
        return $this;
    }
}
