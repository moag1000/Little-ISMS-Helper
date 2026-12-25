<?php

declare(strict_types=1);

namespace App\Service\Report;

use App\Service\ManagementReportService;
use App\Service\PdfExportService;
use DateTime;

/** Renders the management reports of the evidence package as PDFs (moved verbatim from ManagementReportController). */
final readonly class EvidencePackageReports
{
    public function __construct(
        private ManagementReportService $reportService,
        private PdfExportService $pdfExportService,
    ) {
    }

    /**
     * Generate all evidence report PDFs for the ZIP package
     *
     * @return array<string, string> Map of filename => PDF content
     */
    public function generate(DateTime $generatedAt, string $version): array
    {
        $reports = [];

        // Executive Summary PDF
        $summary = $this->reportService->getExecutiveSummary();
        $riskTrends = $this->reportService->getRiskTrendData(12);
        $incidentTrends = $this->reportService->getIncidentTrendData(12);
        $pdfOptions = ['classification' => 'CONFIDENTIAL'];

        $reports['01-executive-summary.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/executive_pdf.html.twig',
            [
                'summary' => $summary,
                'risk_trends' => $riskTrends,
                'incident_trends' => $incidentTrends,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // Risk Management PDF
        $riskReport = $this->reportService->getRiskManagementReport();
        $reports['02-risk-register.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/risk_pdf.html.twig',
            [
                'report' => $riskReport,
                'trends' => $riskTrends,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // Compliance Status PDF
        $complianceReport = $this->reportService->getComplianceStatusReport();
        $reports['03-compliance-status.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/compliance_pdf.html.twig',
            [
                'report' => $complianceReport,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // BCM Report PDF
        $bcmReport = $this->reportService->getBCMReport();
        $biaSummary = $this->reportService->getBIASummary();
        $reports['04-bcm-report.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/bcm_pdf.html.twig',
            [
                'report' => $bcmReport,
                'bia' => $biaSummary,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // Audit Report PDF
        $auditReport = $this->reportService->getAuditManagementReport();
        $reports['05-audit-report.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/audit_pdf.html.twig',
            [
                'report' => $auditReport,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // GDPR / Data Breach PDF
        $dataBreachReport = $this->reportService->getDataBreachReport();
        $reports['06-data-breach-report.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/gdpr_pdf.html.twig',
            [
                'report' => $dataBreachReport,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        // Asset Inventory PDF
        $assetReport = $this->reportService->getAssetManagementReport();
        $reports['07-asset-inventory.pdf'] = $this->pdfExportService->generatePdf(
            'management_reports/assets_pdf.html.twig',
            [
                'report' => $assetReport,
                'generated_at' => $generatedAt,
                'version' => $version,
            ],
            $pdfOptions
        );

        return $reports;
    }
}
