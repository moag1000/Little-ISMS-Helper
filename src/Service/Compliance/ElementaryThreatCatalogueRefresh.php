<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Command\LoadElementaryThreatsCommand;

/**
 * Keeps the catalogue of the elementary threats (G 0.1 to G 0.47, BSI 200-3) loaded after every deploy
 * (post-update step, no command line). It is a global catalogue without tenant data, so it is always
 * loaded; the pages that use it are gated by the module `bsi_grundschutz`.
 */
final class ElementaryThreatCatalogueRefresh
{
    public function __construct(private readonly LoadElementaryThreatsCommand $loader)
    {
    }

    /** @return int number of threats written or updated */
    public function refresh(): int
    {
        $stats = $this->loader->loadThreats(true);

        return $stats['created'] + $stats['updated'];
    }
}
