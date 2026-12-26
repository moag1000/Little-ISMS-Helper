<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Attribute\ApiReadOnlyEvidence;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Regulation (EU) 2024/2847 (Cyber Resilience Act) Art. 14: the manufacturer of a product with digital elements
 * notifies an actively exploited vulnerability (paragraph 1) or a severe incident having an impact on the security
 * of the product (paragraph 3) to the CSIRT and ENISA — early warning, notification, final report. The incident is
 * the record of the event; the manufacturer's assessment says which of the two it is, and the
 * {@see \App\Service\Incident\ReportingPlanner} derives the deadlines from it. Like the NIS-2 and DORA reports,
 * the report times are evidence of their own: only "mark as reported" in
 * {@see \App\Controller\IncidentReportingController} writes them.
 */
trait IncidentCraReportingTrait
{
    use IncidentDoraClassificationTrait;

    public const string CRA_ACTIVELY_EXPLOITED_VULNERABILITY = 'actively_exploited_vulnerability';
    public const string CRA_SEVERE_INCIDENT = 'severe_incident';
    public const array CRA_KINDS = [self::CRA_ACTIVELY_EXPLOITED_VULNERABILITY, self::CRA_SEVERE_INCIDENT];

    /** Art. 14 (1) or (3); null = the event is not a CRA reporting case (or not assessed yet). */
    #[ORM\Column(length: 40, nullable: true)]
    #[Groups(['incident:read']), ApiReadOnlyEvidence('assessment by a manager in the incident (CRA Art. 14)'), Assert\Choice(choices: self::CRA_KINDS)]
    private ?string $craKind = null;

    /** Art. 14 (2) (c): the final report on a vulnerability is due 14 days after this measure is available. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ApiReadOnlyEvidence('recorded in the incident (CRA Art. 14 (2) (c))')]
    private ?DateTimeImmutable $craMeasureAvailableAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ApiReadOnlyEvidence('mark as reported (CRA Art. 14)')]
    private ?DateTimeImmutable $craEarlyWarningReportedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ApiReadOnlyEvidence('mark as reported (CRA Art. 14)')]
    private ?DateTimeImmutable $craNotificationReportedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read']), ApiReadOnlyEvidence('mark as reported (CRA Art. 14)')]
    private ?DateTimeImmutable $craFinalReportSubmittedAt = null;

    public function getCraKind(): ?string
    {
        return $this->craKind;
    }

    public function setCraKind(?string $craKind): static
    {
        $this->craKind = $craKind;
        return $this;
    }

    public function getCraMeasureAvailableAt(): ?DateTimeImmutable
    {
        return $this->craMeasureAvailableAt;
    }

    public function setCraMeasureAvailableAt(?DateTimeImmutable $at): static
    {
        $this->craMeasureAvailableAt = $at;
        return $this;
    }

    public function getCraEarlyWarningReportedAt(): ?DateTimeImmutable
    {
        return $this->craEarlyWarningReportedAt;
    }

    public function setCraEarlyWarningReportedAt(?DateTimeImmutable $at): static
    {
        $this->craEarlyWarningReportedAt = $at;
        return $this;
    }

    public function getCraNotificationReportedAt(): ?DateTimeImmutable
    {
        return $this->craNotificationReportedAt;
    }

    public function setCraNotificationReportedAt(?DateTimeImmutable $at): static
    {
        $this->craNotificationReportedAt = $at;
        return $this;
    }

    public function getCraFinalReportSubmittedAt(): ?DateTimeImmutable
    {
        return $this->craFinalReportSubmittedAt;
    }

    public function setCraFinalReportSubmittedAt(?DateTimeImmutable $at): static
    {
        $this->craFinalReportSubmittedAt = $at;
        return $this;
    }
}
