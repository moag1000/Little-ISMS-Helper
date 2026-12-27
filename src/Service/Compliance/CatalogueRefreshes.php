<?php

declare(strict_types=1);

namespace App\Service\Compliance;

/**
 * The catalogue refreshes of the post-update run in one place (KRITIS, ISO 22301 and BSI Grundschutz++ requirement
 * catalogues, derived mapping libraries, elementary threats of BSI 200-3, seeded NIS2 ↔ ISO 27001 mappings), so the runner itself stays small.
 */
final class CatalogueRefreshes
{
    public function __construct(
        public readonly KritisRequirementCatalogueRefresh $kritis,
        public readonly Iso22301RequirementCatalogueRefresh $iso22301,
        public readonly GsppRequirementCatalogueRefresh $gspp,
        public readonly DerivedMappingLibraryRefresh $derivedMappings,
        public readonly ElementaryThreatCatalogueRefresh $elementaryThreats,
        public readonly Nis2Iso27001MappingRefresh $nis2Mappings,
    ) {
    }
}
