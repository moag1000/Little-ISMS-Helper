<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\Setup\SetupSampleDataImportJob;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The status text the sample-data poller shows. DataImportService is final and needs the
 * full container, so run() itself is not exercised here.
 */
final class SetupSampleDataImportJobTest extends TestCase
{
    #[Test]
    public function summarizeCountsSuccessesOnly(): void
    {
        $results = [['status' => 'success', 'name' => 'a'], ['status' => 'success', 'name' => 'b'], ['status' => 'skipped', 'name' => 'c']];

        self::assertSame('2 Sample-Imports erfolgreich', SetupSampleDataImportJob::summarize($results));
    }

    #[Test]
    public function summarizeListsErrorsWithNameAndMessage(): void
    {
        $results = [
            ['status' => 'success', 'name' => 'a'],
            ['status' => 'error', 'name' => 'risks', 'message' => 'kaputt'],
            ['status' => 'error', 'name' => 'assets', 'message' => 'weg'],
        ];

        self::assertSame(
            '1 Sample-Imports erfolgreich (2 Fehler: risks: kaputt; assets: weg)',
            SetupSampleDataImportJob::summarize($results),
        );
    }
}
