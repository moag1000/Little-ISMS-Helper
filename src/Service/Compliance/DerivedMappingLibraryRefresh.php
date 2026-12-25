<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Service\MappingLibraryLoader;

/**
 * Re-reads the derived pivot mapping libraries after a deploy (post-update step, no command line), so the
 * central review reaches instances that loaded them earlier: confirmed pairs get their approval and citation,
 * dropped pairs are retired. A library whose frameworks are not loaded is skipped by the loader itself.
 */
final class DerivedMappingLibraryRefresh
{
    public function __construct(
        private readonly MappingLibraryLoader $loader,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return int number of libraries read */
    public function refresh(): int
    {
        $read = 0;
        foreach (glob($this->projectDir . '/fixtures/library/mappings/*_derived_v1.yaml') ?: [] as $file) {
            // The BSI expert-reviewed library has its own provenance and is not part of the derived pivot set.
            if (str_contains($file, 'bsi-it-grundschutz_to_bsi-gspp')) {
                continue;
            }
            $result = $this->loader->load($file);
            if ($result['success']) {
                ++$read;
            }
        }

        return $read;
    }
}
