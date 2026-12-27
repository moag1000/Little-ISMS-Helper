<?php

declare(strict_types=1);

namespace App\Job;

use Symfony\Component\Translation\TranslatableMessage;
use App\Exception\Tenant\TenantNotFoundException;
use App\Service\Job\JobTenantScope;
use App\Service\Privacy\Art30Register;
use App\Service\ProcessingActivityService;
use Symfony\Component\HttpKernel\KernelInterface;
use App\Util\CsvSanitizer;

/**
 * Async admin job: dump the GDPR Verzeichnis von Verarbeitungstätigkeiten
 * (VVT / Records of Processing Activities, GDPR Art. 30) to a CSV file
 * under var/exports/<jobId>.csv.
 *
 * Mirrors {@see \App\Controller\ProcessingActivityController::exportCsv()}
 * — same columns ({@see Art30Register::csvHeader()}), same CSV-injection sanitization.
 *
 * Module-gate (privacy) is enforced by the dispatching controller, not
 * the job — once a job is queued, the worker has no HTTP request scope
 * to re-check.
 */
final class ExportProcessingActivityVvtJob implements AsyncJobInterface
{
    public function __construct(
        private readonly ProcessingActivityService $processingActivityService,
        private readonly KernelInterface $kernel,
        private readonly JobTenantScope $tenantScope,
        private readonly Art30Register $register,
    ) {
    }

    public function run(JobContext $ctx): void
    {
        $ctx->message(new TranslatableMessage('export.vvt.loading', [], 'job_steps'));
        // The VVT is per organisation (GDPR Art. 30) — no instance-wide variant.
        $tenant = $this->tenantScope->resolve($ctx)
            ?? throw new TenantNotFoundException(null, 'The VVT export needs an organisation scope.');
        $exportData = $this->processingActivityService->generateVVTExport($tenant);
        /** @var list<array<string, mixed>> $activities */
        $activities = $exportData['processing_activities'] ?? [];
        $total = count($activities);

        $ctx->progress(0, max($total, 1), new TranslatableMessage('export.vvt.building', ['%count%' => $total], 'job_steps'));

        $path = $this->path($ctx->getJobId());
        $this->ensureExportDir(dirname($path));

        $handle = fopen($path, 'w');
        if ($handle === false) {
            // @intentional-assertion: disk write failure
            throw new \RuntimeException(sprintf('Failed to open export file "%s" for writing.', $path));
        }

        try {
            $header = array_map([CsvSanitizer::class, 'sanitize'], $this->register->csvHeader());
            fputcsv($handle, $header, escape: '\\');

            foreach ($activities as $i => $pa) {
                $row = $this->register->csvRow($pa);
                fputcsv($handle, array_map([CsvSanitizer::class, 'sanitize'], $row), escape: '\\');

                if (($i + 1) % 50 === 0 || $i + 1 === $total) {
                    $ctx->progress($i + 1, max($total, 1), new TranslatableMessage('export.wrote', ['%done%' => $i + 1, '%total%' => $total], 'job_steps'));
                }
            }
        } finally {
            fclose($handle);
        }

        $size = (int) (@filesize($path) ?: 0);
        $ctx->progress($total, max($total, 1), new TranslatableMessage('export.vvt.done', ['%count%' => $total, '%file%' => basename($path), '%kb%' => (int) round($size / 1024)], 'job_steps'));
    }

    private function ensureExportDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }

    private function path(string $jobId): string
    {
        return $this->kernel->getProjectDir() . '/var/exports/' . $jobId . '.csv';
    }
}
