<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use Doctrine\ORM\Mapping as ORM;

/**
 * Flags of the organisation that decide which reporting duties the
 * {@see \App\Service\Incident\ReportingPlanner} applies to its incidents.
 */
trait TenantReportingFlagsTrait
{
    /**
     * Trust service provider (eIDAS Regulation (EU) No 910/2014 Art. 3 (19)): NIS-2 Art. 23 (4) subparagraph 2 —
     * the incident notification is due 24 hours after awareness instead of 72 (Incident::getDetailedNotificationDeadline()).
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $nis2TrustServiceProvider = false;

    /**
     * Manufacturer of products with digital elements (Regulation (EU) 2024/2847 Art. 3 (13)): Art. 14 applies from
     * 11 September 2026 — actively exploited vulnerabilities and severe incidents of such a product are reported
     * to the CSIRT and ENISA (ReportingPlanner).
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $craManufacturer = false;

    public function isNis2TrustServiceProvider(): bool
    {
        return $this->nis2TrustServiceProvider;
    }

    public function setNis2TrustServiceProvider(bool $value): static
    {
        $this->nis2TrustServiceProvider = $value;
        return $this;
    }

    public function isCraManufacturer(): bool
    {
        return $this->craManufacturer;
    }

    public function setCraManufacturer(bool $value): static
    {
        $this->craManufacturer = $value;
        return $this;
    }
}
