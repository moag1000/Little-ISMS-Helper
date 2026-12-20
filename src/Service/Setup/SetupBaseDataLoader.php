<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Service\Compliance\MappingSeedService;
use App\Service\ComplianceFrameworkLoaderService;
use App\Service\DataImportService;

/**
 * Step 9 of the setup wizard: base data, the frameworks chosen in step 8 with the mappings between them
 * and, if wanted, the starter baseline. Everything here is repeatable, so a failed run is started again.
 * The organisation has to exist first (controls and the baseline belong to it).
 */
final class SetupBaseDataLoader
{
    public function __construct(
        private readonly DataImportService $dataImport,
        private readonly ComplianceFrameworkLoaderService $frameworks,
        private readonly MappingSeedService $mappings,
        private readonly SetupBaselineApplier $baseline,
    ) {
    }

    /**
     * @param list<string>     $modules
     * @param list<string>     $frameworkCodes
     * @param callable(): void $heartbeat      called after every part, so the poller sees the worker is alive
     *
     * @return array{message: string, errors: list<string>}
     */
    public function import(array $modules, array $frameworkCodes, bool $applyBaseline, callable $heartbeat): array
    {
        $imported = 0;
        $errors = [];
        foreach ($this->dataImport->importBaseData($modules)['results'] as $result) {
            if ($result['status'] === 'success') {
                ++$imported;
            } elseif ($result['status'] === 'error') {
                $errors[] = $result['name'] . ': ' . $result['message'];
            }
        }
        $heartbeat();

        $loaded = [];
        foreach ($frameworkCodes as $code) {
            $result = $this->frameworks->loadFramework($code);
            // success=false also means "already loaded" on a repeated run
            if ($result['success'] || $this->frameworks->isFrameworkLoaded($code)) {
                $loaded[] = $code;
            } else {
                $errors[] = $code . ': ' . $result['message'];
            }
            $heartbeat();
        }
        $mappings = $this->mappings->seedAvailablePairs($loaded);
        if ($mappings['failed'] > 0) {
            $errors[] = sprintf('%d Zuordnung(en) zwischen Rahmenwerken fehlgeschlagen', $mappings['failed']);
        }
        $heartbeat();

        $message = sprintf('%d Imports, %d Rahmenwerke geladen', $imported, count($loaded));
        if ($applyBaseline) {
            $message .= ' | ' . $this->baseline->applyGenericStarterBaseline();
        }
        if ($errors !== []) {
            $message .= sprintf(' (%d Fehler: %s)', count($errors), implode('; ', $errors));
        }

        return ['message' => $message, 'errors' => $errors];
    }
}
