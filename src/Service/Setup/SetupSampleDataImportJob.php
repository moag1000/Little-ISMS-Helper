<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Service\DataImportService;

/**
 * Setup wizard step 10: the background part of "import sample data". Writes success
 * (with a summary) or failure into the file-based job status 'sample_data'; never throws.
 */
final class SetupSampleDataImportJob
{
    public const JOB = 'sample_data';

    public function __construct(
        private readonly DataImportService $dataImportService,
        private readonly SetupJobStatusService $jobStatusService,
    ) {
    }

    /**
     * @param array<array-key, mixed> $selectedSamples
     * @param array<array-key, mixed> $selectedModules
     */
    public function run(array $selectedSamples, array $selectedModules): void
    {
        try {
            $result = $this->dataImportService->importSampleData($selectedSamples, $selectedModules);
            $this->jobStatusService->succeed(self::JOB, self::summarize($result['results']));
        } catch (\Throwable $e) {
            $this->jobStatusService->fail(self::JOB, $e->getMessage());
        }
    }

    /**
     * @param iterable<array<string, string>> $results
     */
    public static function summarize(iterable $results): string
    {
        $successCount = 0;
        $errorCount = 0;
        $details = [];
        foreach ($results as $importResult) {
            if ($importResult['status'] === 'success') {
                $successCount++;
            } elseif ($importResult['status'] === 'error') {
                $errorCount++;
                $details[] = $importResult['name'] . ': ' . $importResult['message'];
            }
        }

        return sprintf(
            '%d Sample-Imports erfolgreich%s',
            $successCount,
            $errorCount > 0 ? ' (' . $errorCount . ' Fehler: ' . implode('; ', $details) . ')' : ''
        );
    }
}
