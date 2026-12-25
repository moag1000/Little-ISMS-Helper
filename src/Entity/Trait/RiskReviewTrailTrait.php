<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Attribute\ApiReadOnlyEvidence;
use App\Entity\Incident;
use App\Util\ImmutableDate;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Review trail of a risk: when it was last reviewed, and when/why it was last reassessed after an incident.
 * `Risk::$reviewDate` stays the NEXT review.
 */
trait RiskReviewTrailTrait
{
    /** Day of the last confirmed periodic review ("Review bestätigen"). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['risk:read'])]
    #[ApiReadOnlyEvidence('"Review bestätigen"')]
    private ?DateTimeImmutable $lastReviewDate = null;

    /**
     * Audit trail: when was this risk last reassessed in direct response to an incident (and which incident
     * triggered it)? Set by IncidentController::reassessLinkedRisk().
     */
    #[ORM\Column(name: 'last_incident_reassessment_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastIncidentReassessmentAt = null;

    #[ORM\ManyToOne(targetEntity: Incident::class)]
    #[ORM\JoinColumn(name: 'last_incident_reassessment_incident_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Incident $lastIncidentReassessmentIncident = null;

    public function getLastReviewDate(): ?DateTimeImmutable
    {
        return $this->lastReviewDate;
    }

    public function setLastReviewDate(?DateTimeInterface $lastReviewDate): static
    {
        $this->lastReviewDate = ImmutableDate::of($lastReviewDate);
        return $this;
    }

    public function getLastIncidentReassessmentAt(): ?DateTimeImmutable
    {
        return $this->lastIncidentReassessmentAt;
    }

    public function setLastIncidentReassessmentAt(?DateTimeImmutable $at): static
    {
        $this->lastIncidentReassessmentAt = $at;
        return $this;
    }

    public function getLastIncidentReassessmentIncident(): ?Incident
    {
        return $this->lastIncidentReassessmentIncident;
    }

    public function setLastIncidentReassessmentIncident(?Incident $incident): static
    {
        $this->lastIncidentReassessmentIncident = $incident;
        return $this;
    }
}
