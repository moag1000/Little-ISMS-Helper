<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Attribute\ModuleField;
use App\Entity\ElementaryThreat;
use App\Entity\ThreatIntelligence;
use App\Entity\Vulnerability;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

/**
 * Links of a risk to the sources of its threat: the elementary threat of BSI 200-3 (module `bsi_grundschutz`),
 * the threat-intelligence entry and the vulnerability (module `vulnerability_intel`).
 */
trait RiskThreatLinksTrait
{
    /**
     * Elementary threat (G 0.1 to G 0.47, BSI 200-3) this risk assesses. One risk per threat and target object
     * (the asset), so the threat overview of an asset shows what is assessed and what is open.
     */
    #[ORM\ManyToOne(targetEntity: ElementaryThreat::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['risk:read', 'risk:write']), ModuleField('bsi_grundschutz')]
    #[MaxDepth(1)]
    private ?ElementaryThreat $elementaryThreat = null;

    /**
     * Link to ThreatIntelligence entity for structured threat data
     */
    #[ORM\ManyToOne(targetEntity: ThreatIntelligence::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['risk:read', 'risk:write']), ModuleField('vulnerability_intel')]
    #[MaxDepth(1)]
    private ?ThreatIntelligence $threatIntelligence = null;

    /**
     * Link to Vulnerability entity for structured vulnerability data
     */
    #[ORM\ManyToOne(targetEntity: Vulnerability::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['risk:read', 'risk:write']), ModuleField('vulnerability_intel')]
    #[MaxDepth(1)]
    private ?Vulnerability $linkedVulnerability = null;

    public function getElementaryThreat(): ?ElementaryThreat
    {
        return $this->elementaryThreat;
    }

    public function setElementaryThreat(?ElementaryThreat $elementaryThreat): static
    {
        $this->elementaryThreat = $elementaryThreat;
        return $this;
    }

    public function getThreatIntelligence(): ?ThreatIntelligence
    {
        return $this->threatIntelligence;
    }

    public function setThreatIntelligence(?ThreatIntelligence $threatIntelligence): static
    {
        $this->threatIntelligence = $threatIntelligence;
        return $this;
    }

    public function getLinkedVulnerability(): ?Vulnerability
    {
        return $this->linkedVulnerability;
    }

    public function setLinkedVulnerability(?Vulnerability $linkedVulnerability): static
    {
        $this->linkedVulnerability = $linkedVulnerability;
        return $this;
    }
}
