<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Attribute\{ApiReadOnlyEvidence, ModuleField, OnlyCalledFrom};
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * DORA Art. 19 (4) (a) with Delegated Regulation (EU) 2025/301 Art. 5: the
 * initial notification is due four hours after the incident was classified
 * as major, at the latest 24 hours after the entity became aware of it; a
 * classification later than those 24 hours gives four hours from the
 * classification (Art. 5 (2)). The moment of the classification is therefore
 * evidence of its own: the save that sets the classification to major stamps
 * it ({@see \App\EventListener\DoraMajorClassificationStamper}), a correction
 * to an earlier time needs a reason and is audit-logged
 * ({@see \App\Controller\IncidentReportingController::correctClassifiedAt()}).
 * The {@see \App\Service\Incident\ReportingPlanner} reads it.
 */
trait IncidentDoraClassificationTrait
{
    use IncidentDoraImpactTrait;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ModuleField('nis2_dora'), ApiReadOnlyEvidence('classification as major (DORA RTS 2025/301 Art. 5)')]
    private ?DateTimeImmutable $doraMajorClassifiedAt = null;

    /**
     * RTS 2025/301 Art. 5 (1) (b)/(c): the latest updated intermediate report; the final report is due one month
     * after it. Written only by "mark as reported" (IncidentReportingController), never before the intermediate report.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ModuleField('nis2_dora'), ApiReadOnlyEvidence('mark as reported (DORA RTS 2025/301 Art. 5)')]
    private ?DateTimeImmutable $doraIntermediateUpdatedAt = null;

    public function getDoraIntermediateUpdatedAt(): ?DateTimeImmutable
    {
        return $this->doraIntermediateUpdatedAt;
    }

    #[OnlyCalledFrom(
        callers: [\App\Controller\IncidentReportingController::class],
        reason: 'an updated intermediate report is recorded by "mark as reported" (S12)',
        marker: '@dora-classified-at-ok',
        identifier: 'incident.doraIntermediateUpdatedAt',
    )]
    public function setDoraIntermediateUpdatedAt(?DateTimeImmutable $updatedAt): static
    {
        $this->doraIntermediateUpdatedAt = $updatedAt;
        return $this;
    }

    public function getDoraMajorClassifiedAt(): ?DateTimeImmutable
    {
        return $this->doraMajorClassifiedAt;
    }

    #[OnlyCalledFrom(
        callers: [
            \App\EventListener\DoraMajorClassificationStamper::class,
            \App\Controller\IncidentReportingController::class,
        ],
        reason: 'the classification time is stamped by the save that classifies the incident as major, corrected only with a reason',
        marker: '@dora-classified-at-ok',
        identifier: 'incident.doraMajorClassifiedAt',
    )]
    public function setDoraMajorClassifiedAt(?DateTimeImmutable $classifiedAt): static
    {
        $this->doraMajorClassifiedAt = $classifiedAt;
        return $this;
    }
}
