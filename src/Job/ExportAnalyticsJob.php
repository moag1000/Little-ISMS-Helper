<?php

declare(strict_types=1);

namespace App\Job;

use Symfony\Component\Translation\TranslatableMessage;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Repository\ControlRepository;
use App\Repository\RiskRepository;
use App\Service\Job\JobTenantScope;
use Symfony\Component\HttpKernel\KernelInterface;
use App\Util\CsvSanitizer;

/**
 * Async admin job: dump analytics dataset slices (risks / assets /
 * compliance controls) to a CSV file under var/exports/<jobId>.csv.
 *
 * Mirrors {@see \App\Controller\AnalyticsController::exportData()} — same
 * column layout, same CSV-injection sanitization. The original sync route
 * built the entire CSV in PHP memory and returned a Response (not even
 * streamed), which trips PHP-FPM on large tenant trees (10k+ risks).
 *
 * Args:
 *   type ('risks'|'assets'|'compliance') Dataset slice. Validated by both
 *                                        dispatcher and job. Default 'risks'.
 *   + the tenant scope from {@see JobTenantScope::argsForCurrentUser()}.
 *     Every query is scoped to that tenant explicitly (the Doctrine tenant
 *     filter is unarmed outside the HTTP request); a job without scope fails.
 */
final class ExportAnalyticsJob implements AsyncJobInterface
{
    public const array ALLOWED_TYPES = ['risks', 'assets', 'compliance'];

    public function __construct(
        private readonly RiskRepository $riskRepository,
        private readonly AssetRepository $assetRepository,
        private readonly ControlRepository $controlRepository,
        private readonly JobTenantScope $tenantScope,
        private readonly KernelInterface $kernel,
    ) {
    }

    public function run(JobContext $ctx): void
    {
        $type = (string) $ctx->arg('type', 'risks');
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            // @intentional-assertion: dispatcher must whitelist type
            throw new \RuntimeException(sprintf('Unsupported analytics export type "%s".', $type));
        }

        $tenant = $this->tenantScope->resolve($ctx);

        $ctx->message(new TranslatableMessage('export.analytics.loading', ['%type%' => $type], 'job_steps'));
        $rows = $this->rows($type, $tenant);

        $total = max(count($rows) - 1, 0); // exclude header for progress display
        $ctx->progress(0, max($total, 1), new TranslatableMessage('export.analytics.writing', ['%count%' => $total], 'job_steps'));

        $path = $this->path($ctx->getJobId());
        $this->ensureExportDir(dirname($path));

        $handle = fopen($path, 'w');
        if ($handle === false) {
            // @intentional-assertion: disk write failure
            throw new \RuntimeException(sprintf('Failed to open export file "%s" for writing.', $path));
        }

        try {
            foreach ($rows as $i => $row) {
                fputcsv($handle, array_map([CsvSanitizer::class, 'sanitize'], $row), escape: '\\');
                if ($i > 0 && ($i % 100 === 0 || $i === count($rows) - 1)) {
                    $ctx->progress($i, max($total, 1), new TranslatableMessage('export.wrote', ['%done%' => $i, '%total%' => $total], 'job_steps'));
                }
            }
        } finally {
            fclose($handle);
        }

        $size = (int) (@filesize($path) ?: 0);
        $ctx->progress($total, max($total, 1), new TranslatableMessage('export.analytics.done', ['%count%' => $total, '%type%' => $type, '%file%' => basename($path), '%kb%' => (int) round($size / 1024)], 'job_steps'));
    }

    /**
     * CSV rows (header first) of one export type, scoped to $tenant — shared
     * with the synchronous export so both apply the same organisation scope.
     *
     * @param value-of<self::ALLOWED_TYPES> $type
     * @param Tenant|null $tenant null ONLY for the instance-wide SUPER_ADMIN export
     *
     * @return list<list<mixed>>
     */
    public function rows(string $type, ?Tenant $tenant): array
    {
        return match ($type) {
            'risks' => $this->buildRiskRows($tenant),
            'assets' => $this->buildAssetRows($tenant),
            'compliance' => $this->buildComplianceRows($tenant),
        };
    }

    /**
     * @return list<list<mixed>>
     */
    private function buildRiskRows(?Tenant $tenant): array
    {
        $risks = $this->riskRepository->findBy($this->criteria($tenant)); // @phpstan-ignore tenant.unscopedBackgroundQuery (empty criteria only for a SUPER_ADMIN without organisation, set by JobTenantScope)
        $data = [
            ['ID', 'Title', 'Probability', 'Impact', 'Risk Level', 'Status', 'Created At'],
        ];
        foreach ($risks as $risk) {
            assert($risk instanceof Risk);
            $data[] = [
                $risk->getId(),
                $risk->getTitle(),
                $risk->getProbability(),
                $risk->getImpact(),
                $risk->getInherentRiskLevel(),
                $risk->getStatus()?->value,
                $risk->getCreatedAt()?->format('Y-m-d'),
            ];
        }
        return $data;
    }

    /**
     * @return list<list<mixed>>
     */
    private function buildAssetRows(?Tenant $tenant): array
    {
        $assets = $this->assetRepository->findBy($this->criteria($tenant)); // @phpstan-ignore tenant.unscopedBackgroundQuery (empty criteria only for a SUPER_ADMIN without organisation, set by JobTenantScope)
        $data = [
            ['ID', 'Name', 'Type', 'Criticality', 'Owner', 'Created At'],
        ];
        foreach ($assets as $asset) {
            $data[] = [
                $asset->getId(),
                $asset->getName(),
                $asset->getAssetType(),
                $asset->getConfidentialityValue() . '/' . $asset->getIntegrityValue() . '/' . $asset->getAvailabilityValue(),
                $asset->getEffectiveOwner() ?? 'N/A',
                $asset->getCreatedAt()?->format('Y-m-d'),
            ];
        }
        return $data;
    }

    /**
     * @return list<list<mixed>>
     */
    private function buildComplianceRows(?Tenant $tenant): array
    {
        $controls = $this->controlRepository->findBy($this->criteria($tenant)); // @phpstan-ignore tenant.unscopedBackgroundQuery (empty criteria only for a SUPER_ADMIN without organisation, set by JobTenantScope)
        $data = [
            ['Control ID', 'Name', 'Status', 'Implementation Date'],
        ];
        foreach ($controls as $control) {
            $data[] = [
                $control->getControlId(),
                $control->getName(),
                $control->getImplementationStatus(),
                $control->getLastReviewDate() ? $control->getLastReviewDate()->format('Y-m-d') : 'N/A',
            ];
        }
        return $data;
    }

    /**
     * Query criteria for the resolved scope. An empty criteria array (all
     * rows) only happens for the explicit instance-wide SUPER_ADMIN export.
     *
     * @return array<string, Tenant>
     */
    private function criteria(?Tenant $tenant): array
    {
        return $tenant !== null ? ['tenant' => $tenant] : [];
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
