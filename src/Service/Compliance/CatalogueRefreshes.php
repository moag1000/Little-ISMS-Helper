<?php

declare(strict_types=1);

namespace App\Service\Compliance;

/**
 * The catalogue refreshes of the post-update run in one place (KRITIS and ISO 22301 requirement catalogues,
 * derived mapping libraries), so the runner itself stays small.
 */
final class CatalogueRefreshes
{
    public function __construct(
        public readonly KritisRequirementCatalogueRefresh $kritis,
        public readonly Iso22301RequirementCatalogueRefresh $iso22301,
        public readonly DerivedMappingLibraryRefresh $derivedMappings,
    ) {
    }
}
