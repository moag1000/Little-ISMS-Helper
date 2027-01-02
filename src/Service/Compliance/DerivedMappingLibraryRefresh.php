<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Repository\ComplianceMappingRepository;
use App\Service\MappingLibraryLoader;

/**
 * Re-reads the derived pivot mapping libraries after a deploy (post-update step, no command line), so the
 * central review reaches instances that loaded them earlier: confirmed pairs get their approval and citation,
 * dropped pairs are retired. A library whose frameworks are not loaded is skipped by the loader itself.
 *
 * Also re-reads libraries whose content was corrected after publication ({@see CORRECTED_LIBRARIES}), but only where
 * the instance already holds rows of that library: the loader updates relationship, confidence and source label, and
 * recomputes the percentage of rows nobody worked on by hand; hand-edited rows keep their percentage.
 */
final class DerivedMappingLibraryRefresh
{
    /** Library id (= `source` tag of its rows) to file name. */
    private const CORRECTED_LIBRARIES = [
        'bsi-c5-2026_to_nis2-art21_v1.0' => 'bsi-c5-2026_to_nis2-art21_v1.0.yaml',
        'nis2-art21_to_bsi-c5-2026_v1.0' => 'nis2-art21_to_bsi-c5-2026_v1.0.yaml',
        'nis2-art21_to_bsi-it-grundschutz_v1.0' => 'nis2-art21_to_bsi-it-grundschutz_v1.0.yaml',
        'bsi-it-grundschutz_to_nis2-art21_v1.0' => 'bsi-it-grundschutz_to_nis2-art21_v1.0.yaml',
    ];

    public function __construct(
        private readonly MappingLibraryLoader $loader,
        private readonly ComplianceMappingRepository $mappings,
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

        foreach (self::CORRECTED_LIBRARIES as $tag => $file) {
            if ($this->mappings->count(['source' => $tag]) === 0) {
                continue;
            }
            if ($this->loader->load($this->projectDir . '/fixtures/library/mappings/' . $file)['success']) {
                ++$read;
            }
        }

        return $read;
    }
}
