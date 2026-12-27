<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * #1702: the step texts of a job reach the page as written. A literal or `sprintf()` text is read in one language
 * only; a `TranslatableMessage` in the `job_steps` domain follows the person who started the job.
 *
 * The operator jobs below still carry literal texts (a number per file that may only shrink). Every other job,
 * and every new one, writes translatable steps.
 */
final class JobStepTextsAreTranslatableTest extends TestCase
{
    private const OPERATOR_JOBS_WITH_LITERAL_TEXTS = [
        'AssignOrphansJob' => 6,
        'AsyncJobInterface' => 1,
        'CreateBackupJob' => 3,
        'ExecutePendingMigrationsJob' => 2,
        'FixAllOrphansJob' => 5,
        'FixTenantMismatchesJob' => 4,
        'GenerateSecurityAuditJob' => 2,
        'LoadStarterPackJob' => 3,
        'QuickFixApplyMigrationsJob' => 6,
        'QuickFixForceSchemaUpdateJob' => 3,
        'QuickFixReconcileSchemaJob' => 6,
        'QuickFixRepairAllJob' => 10,
        'QuickFixRepairOrphansJob' => 7,
        'QuickFixRepairTenantMismatchesJob' => 5,
        'ReassignEntityJob' => 3,
        'ReconcileSchemaJob' => 1,
        'RestoreBackupJob' => 2,
        'RunFullIntegrityCheckJob' => 6,
        'ScanBrokenReferencesJob' => 5,
        'ScanDuplicatesJob' => 3,
        'ScanHealthIssuesJob' => 5,
        'ScanOrphansJob' => 3,
    ];

    #[Test]
    public function noJobWritesMoreLiteralStepTextsThanItDidBefore(): void
    {
        $problems = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Job/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            $count = preg_match_all('/\$ctx->(?:progress\([^,;]+,[^,;]+,\s*|message\(\s*)(?:sprintf\(|[\'"])/', (string) file_get_contents($file));
            $allowed = self::OPERATOR_JOBS_WITH_LITERAL_TEXTS[$name] ?? 0;
            if ($count > $allowed) {
                $problems[] = sprintf('%s: %d literal step text(s), %d allowed — use TranslatableMessage(…, [], \'jobs\')', $name, $count, $allowed);
            }
        }

        self::assertSame([], $problems);
    }
}
