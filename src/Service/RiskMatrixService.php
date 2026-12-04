<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\{Risk, Tenant};
use App\Repository\RiskRepository;
use App\Risk\RiskMatrixThresholds;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Risk Matrix Service
 *
 * Provides risk assessment matrix generation and visualization for ISO 27001 compliance.
 * Implements a 5x5 risk matrix (likelihood × impact) with automatic risk level calculation.
 *
 * Features:
 * - Risk matrix generation with visual representation
 * - Automatic risk level calculation (critical, high, medium, low)
 * - Statistical analysis and grouping by risk level
 * - Chart.js heatmap data generation
 * - Localized likelihood and impact labels (via TranslatorInterface + risk domain)
 * - CSS class and color mappings for visualization
 *
 * Risk-band thresholds are owned by {@see RiskMatrixThresholds} (single source
 * of truth, ISO 27001 Cl. 6.1.2 b). Do NOT re-introduce inline thresholds.
 */
final class RiskMatrixService
{
    private const int MATRIX_SIZE = 5;

    public function __construct(
        private readonly RiskRepository $riskRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array<int, string> */
    private function getLikelihoodLabels(): array
    {
        $labels = [];
        for ($i = 1; $i <= self::MATRIX_SIZE; $i++) {
            $labels[$i] = $this->translator->trans('risk.matrix.likelihood.' . $i, [], 'risk');
        }
        return $labels;
    }

    /** @return array<int, string> */
    private function getImpactLabels(): array
    {
        $labels = [];
        for ($i = 1; $i <= self::MATRIX_SIZE; $i++) {
            $labels[$i] = $this->translator->trans('risk.matrix.impact_label.' . $i, [], 'risk');
        }
        return $labels;
    }

    /**
     * Generiert die Risk Assessment Matrix mit allen Risiken. Statistics
     * count each risk in its own organisation's scale; the cell colours use
     * the scale of $tenant (the organisation whose matrix is shown).
     *
     * @return array{
     *     matrix: array<int, array<int, array<Risk>>>,
     *     labels: array{likelihood: array<int, string>, impact: array<int, string>},
     *     statistics: array{total: int, high: int, medium: int, low: int},
     *     riskLevels: array<int, array<int, string>>
     * }
     */
    public function generateMatrix(?array $risks = null, ?Tenant $tenant = null): array
    {
        if ($risks === null) {
            $risks = $this->riskRepository->findAll();
        }

        // Initialize empty matrix
        $matrix = [];
        for ($likelihood = 1; $likelihood <= self::MATRIX_SIZE; $likelihood++) {
            for ($impact = 1; $impact <= self::MATRIX_SIZE; $impact++) {
                $matrix[$likelihood][$impact] = [];
            }
        }

        // Fill matrix with risks
        $statistics = [
            'total' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'critical' => 0,
        ];

        foreach ($risks as $risk) {
            $likelihood = $risk->getProbability() ?? 3;
            $impact = $risk->getImpact() ?? 3;

            // Ensure values are within range
            $likelihood = max(1, min(self::MATRIX_SIZE, $likelihood));
            $impact = max(1, min(self::MATRIX_SIZE, $impact));

            $matrix[$likelihood][$impact][] = $risk;
            $statistics['total']++;

            // Calculate risk level via SSoT
            $level = RiskMatrixThresholds::classify($likelihood * $impact, $risk->getTenant());
            $statistics[$level]++;
        }

        // Generate risk level colors for each cell
        $riskLevels = [];
        for ($likelihood = 1; $likelihood <= self::MATRIX_SIZE; $likelihood++) {
            for ($impact = 1; $impact <= self::MATRIX_SIZE; $impact++) {
                $riskLevels[$likelihood][$impact] = $this->calculateRiskLevel($likelihood, $impact, $tenant);
            }
        }

        return [
            'matrix' => $matrix,
            'labels' => [
                'likelihood' => $this->getLikelihoodLabels(),
                'impact' => $this->getImpactLabels(),
            ],
            'statistics' => $statistics,
            'riskLevels' => $riskLevels,
        ];
    }

    /**
     * Berechnet das Risikolevel basierend auf Likelihood und Impact.
     * Delegiert an die SSoT {@see RiskMatrixThresholds::classify()}, in der
     * Skala der Organisation des Risikos ($tenant, ISO 27001 6.1.2 b).
     */
    public function calculateRiskLevel(int $likelihood, int $impact, ?Tenant $tenant): string
    {
        return RiskMatrixThresholds::classify($likelihood * $impact, $tenant);
    }

    /**
     * Get configured thresholds for use in templates and services.
     *
     * @return array{critical: int, high: int, medium: int}
     */
    public function getThresholds(?Tenant $tenant): array
    {
        return [
            'critical' => RiskMatrixThresholds::criticalMin($tenant),
            'high' => RiskMatrixThresholds::highMin($tenant),
            'medium' => RiskMatrixThresholds::mediumMin($tenant),
        ];
    }

    /**
     * Gibt die CSS-Klasse für ein Risikolevel zurück
     */
    public function getRiskLevelClass(string $level): string
    {
        return match($level) {
            'critical' => 'risk-critical',
            'high' => 'risk-high',
            'medium' => 'risk-medium',
            'low' => 'risk-low',
            default => 'risk-unknown',
        };
    }

    /**
     * Gibt die Farbe für ein Risikolevel zurück
     */
    public function getRiskLevelColor(string $level): string
    {
        return match($level) {
            'critical' => '#dc3545', // Red
            'high' => '#fd7e14',     // Orange
            'medium' => '#ffc107',   // Yellow
            'low' => '#28a745',      // Green
            default => '#6c757d',    // Gray
        };
    }

    /**
     * Generiert Matrix-Daten für Chart.js Heatmap
     */
    public function generateHeatmapData(?array $risks = null, ?Tenant $tenant = null): array
    {
        $matrixData = $this->generateMatrix($risks, $tenant);
        $data = [];

        for ($likelihood = 1; $likelihood <= self::MATRIX_SIZE; $likelihood++) {
            for ($impact = 1; $impact <= self::MATRIX_SIZE; $impact++) {
                $count = count($matrixData['matrix'][$likelihood][$impact]);
                $level = $matrixData['riskLevels'][$likelihood][$impact];

                $data[] = [
                    'x' => $impact,
                    'y' => $likelihood,
                    'v' => $count,
                    'level' => $level,
                    'color' => $this->getRiskLevelColor($level),
                ];
            }
        }

        return $data;
    }

    /**
     * Gibt Risiko-Statistiken zurück
     */
    public function getRiskStatistics(?array $risks = null): array
    {
        if ($risks === null) {
            $risks = $this->riskRepository->findAll();
        }
        $matrixData = $this->generateMatrix($risks);

        return $matrixData['statistics'];
    }

    /**
     * Gruppiert Risiken nach Risikolevel
     */
    public function getRisksByLevel(?array $risks = null): array
    {
        if ($risks === null) {
            $risks = $this->riskRepository->findAll();
        }
        $grouped = [
            'critical' => [],
            'high' => [],
            'medium' => [],
            'low' => [],
        ];

        foreach ($risks as $risk) {
            $likelihood = $risk->getProbability() ?? 3;
            $impact = $risk->getImpact() ?? 3;
            $level = $this->calculateRiskLevel($likelihood, $impact, $risk->getTenant());

            $grouped[$level][] = $risk;
        }

        return $grouped;
    }
}
