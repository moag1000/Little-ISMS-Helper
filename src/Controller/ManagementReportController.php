<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use DateTime;
use DateTimeImmutable;
use App\Controller\Trait\PdfLocaleTrait;
use App\Repository\RiskRepository;
use App\Service\ComplianceAnalyticsService;
use App\Service\Kpi\KpiCatalog;
use App\Service\ManagementReportService;
use App\Service\Report\CertificationReadinessReport;
use App\Service\Report\EvidencePackageReports;
use App\Service\Report\QuarterlyTrendMetrics;
use App\Service\PdfExportService;
use App\Service\ExcelExportService;
use App\Service\RoleDashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Management Report Controller
 *
 * Provides management reporting endpoints for executive dashboards,
 * risk management, BCM, compliance, audit, and asset reports.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/reports/management')]
#[IsGranted('ROLE_AUDITOR')]
class ManagementReportController extends AbstractController
{
    use PdfLocaleTrait;

    public function __construct(
        private readonly ManagementReportService $reportService,
        private readonly PdfExportService $pdfExportService,
        private readonly ExcelExportService $excelExportService,
        private readonly KpiCatalog $kpiCatalog,
        private readonly RoleDashboardService $roleDashboardService,
        private readonly RiskRepository $riskRepository,
        private readonly ComplianceAnalyticsService $complianceAnalyticsService,
        private readonly Security $security,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly CertificationReadinessReport $certificationReadiness,
        private readonly EvidencePackageReports $evidenceReports,
        private readonly QuarterlyTrendMetrics $trendMetrics,
    ) {
    }

    // ===================== REPORT CENTER =====================

    #[Route('/', name: 'app_management_reports', methods: ['GET'])]
    public function index(): Response
    {
        $categories = $this->reportService->getReportCategories();
        $summary = $this->reportService->getExecutiveSummary();

        return $this->render('management_reports/index.html.twig', [
            'categories' => $categories,
            'summary' => $summary,
        ]);
    }

    // ===================== EXECUTIVE REPORTS =====================

    #[Route('/executive', name: 'app_management_reports_executive', methods: ['GET'])]
    public function executive(Request $request): Response
    {
        [$from, $to] = $this->parseDateRange($request);

        $summary = $this->reportService->getExecutiveSummary($from, $to);
        $riskTrends = $this->reportService->getRiskTrendData(6);
        $incidentTrends = $this->reportService->getIncidentTrendData(6);

        return $this->render('management_reports/executive.html.twig', [
            'summary' => $summary,
            'risk_trends' => $riskTrends,
            'incident_trends' => $incidentTrends,
        ]);
    }

    #[Route('/executive/pdf', name: 'app_management_reports_executive_pdf', methods: ['GET'])]
    public function executivePdf(Request $request): Response
    {
        $summary = $this->reportService->getExecutiveSummary();
        $riskTrends = $this->reportService->getRiskTrendData(12);
        $incidentTrends = $this->reportService->getIncidentTrendData(12);

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/executive_pdf.html.twig', [
                'summary' => $summary,
                'risk_trends' => $riskTrends,
                'incident_trends' => $incidentTrends,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'executive_summary_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== RISK MANAGEMENT REPORTS =====================

    #[Route('/risk', name: 'app_management_reports_risk', methods: ['GET']), RequiresModule('risks')]
    public function riskManagement(Request $request): Response
    {
        [$from, $to] = $this->parseDateRange($request);

        $riskReport = $this->reportService->getRiskManagementReport([], $from, $to);
        $trends = $this->reportService->getRiskTrendData(12);

        return $this->render('management_reports/risk.html.twig', [
            'report' => $riskReport,
            'trends' => $trends,
        ]);
    }

    #[Route('/risk/pdf', name: 'app_management_reports_risk_pdf', methods: ['GET']), RequiresModule('risks')]
    public function riskManagementPdf(Request $request): Response
    {
        $riskReport = $this->reportService->getRiskManagementReport();
        $trends = $this->reportService->getRiskTrendData(12);

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/risk_pdf.html.twig', [
                'report' => $riskReport,
                'trends' => $trends,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'risk_management_report_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    #[Route('/risk/excel', name: 'app_management_reports_risk_excel', methods: ['GET']), RequiresModule('risks')]
    public function riskManagementExcel(Request $request): Response
    {
        $riskReport = $this->reportService->getRiskManagementReport();

        $request->getSession()->save();

        $headers = ['ID', 'Title', 'Category', 'Likelihood', 'Impact', 'Risk Score', 'Level', 'Treatment', 'Status', 'Owner'];
        $data = [];

        foreach ($riskReport['risks'] as $risk) {
            $score = $risk->getRiskScore();
            $level = \App\Risk\RiskMatrixThresholds::classify($score, $risk->getTenant()); // translated in the template

            $data[] = [
                $risk->getId(),
                $risk->getTitle(),
                $risk->getCategory(),
                $risk->getProbability(),
                $risk->getImpact(),
                $score,
                $level,
                $risk->getTreatmentStrategy() ? substr($risk->getTreatmentStrategy()->value, 0, 50) : '-',
                $risk->getStatus()?->value,
                $risk->getEffectiveRiskOwner() ?: '-', // S37a: the owner's name, not the address
            ];
        }

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'Risk Management Report');

        // Summary sheet. @csv-sanitize-exempt: counters and fixed labels only
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $summarySheet->setCellValue('A1', 'Risk Management Summary');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $row = 3;
        $summarySheet->setCellValue('A' . $row, 'Total Risks:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['total_risks']);
        $summarySheet->setCellValue('A' . $row, 'Critical:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['level_counts']['critical']);
        $summarySheet->setCellValue('A' . $row, 'High:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['level_counts']['high']);
        $summarySheet->setCellValue('A' . $row, 'Medium:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['level_counts']['medium']);
        $summarySheet->setCellValue('A' . $row, 'Low:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['level_counts']['low']);
        $summarySheet->setCellValue('A' . $row, 'Average Risk Score:');
        $summarySheet->setCellValue('B' . $row++, $riskReport['average_risk_score']);

        $spreadsheet->setActiveSheetIndex(0);
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'risk_management_report_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== BCM REPORTS =====================

    #[Route('/bcm', name: 'app_management_reports_bcm', methods: ['GET']), RequiresModule('bcm')]
    public function bcm(): Response
    {
        $bcmReport = $this->reportService->getBCMReport();
        $biaSummary = $this->reportService->getBIASummary();

        return $this->render('management_reports/bcm.html.twig', [
            'report' => $bcmReport,
            'bia' => $biaSummary,
        ]);
    }

    #[Route('/bcm/pdf', name: 'app_management_reports_bcm_pdf', methods: ['GET']), RequiresModule('bcm')]
    public function bcmPdf(Request $request): Response
    {
        $bcmReport = $this->reportService->getBCMReport();
        $biaSummary = $this->reportService->getBIASummary();

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/bcm_pdf.html.twig', [
                'report' => $bcmReport,
                'bia' => $biaSummary,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'bcm_report_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== COMPLIANCE REPORTS =====================

    #[Route('/compliance', name: 'app_management_reports_compliance', methods: ['GET']), RequiresModule('compliance')]
    public function compliance(Request $request): Response
    {
        [$from, $to] = $this->parseDateRange($request);

        $complianceReport = $this->reportService->getComplianceStatusReport($from, $to);

        return $this->render('management_reports/compliance.html.twig', [
            'report' => $complianceReport,
        ]);
    }

    #[Route('/compliance/pdf', name: 'app_management_reports_compliance_pdf', methods: ['GET']), RequiresModule('compliance')]
    public function compliancePdf(Request $request): Response
    {
        $complianceReport = $this->reportService->getComplianceStatusReport();

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/compliance_pdf.html.twig', [
                'report' => $complianceReport,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'compliance_status_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== AUDIT REPORTS =====================

    #[Route('/audit', name: 'app_management_reports_audit', methods: ['GET']), RequiresModule('audits')]
    public function audit(): Response
    {
        $auditReport = $this->reportService->getAuditManagementReport();

        return $this->render('management_reports/audit.html.twig', [
            'report' => $auditReport,
        ]);
    }

    #[Route('/audit/pdf', name: 'app_management_reports_audit_pdf', methods: ['GET']), RequiresModule('audits')]
    public function auditPdf(Request $request): Response
    {
        $auditReport = $this->reportService->getAuditManagementReport();

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/audit_pdf.html.twig', [
                'report' => $auditReport,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'audit_report_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== ASSET REPORTS =====================

    #[Route('/assets', name: 'app_management_reports_assets', methods: ['GET']), RequiresModule('assets')]
    public function assets(): Response
    {
        $assetReport = $this->reportService->getAssetManagementReport();

        return $this->render('management_reports/assets.html.twig', [
            'report' => $assetReport,
        ]);
    }

    #[Route('/assets/pdf', name: 'app_management_reports_assets_pdf', methods: ['GET']), RequiresModule('assets')]
    public function assetsPdf(Request $request): Response
    {
        $assetReport = $this->reportService->getAssetManagementReport();

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/assets_pdf.html.twig', [
                'report' => $assetReport,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'asset_inventory_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    #[Route('/assets/excel', name: 'app_management_reports_assets_excel', methods: ['GET']), RequiresModule('assets')]
    public function assetsExcel(Request $request): Response
    {
        $assetReport = $this->reportService->getAssetManagementReport();

        $request->getSession()->save();

        $headers = ['ID', 'Name', 'Type', 'Classification', 'Owner', 'Location', 'Status'];
        $data = [];

        foreach ($assetReport['assets'] as $asset) {
            $data[] = [
                $asset->getId(),
                $asset->getName(),
                $asset->getAssetType(),
                $asset->getDataClassification(),
                $asset->getEffectiveOwner() ?? '-',
                $asset->getLocation() ? $asset->getLocation()->getName() : '-',
                $asset->getStatus(),
            ];
        }

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'Asset Inventory');
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'asset_inventory_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== GDPR / DATA BREACH REPORTS =====================

    #[Route('/gdpr', name: 'app_management_reports_gdpr', methods: ['GET']), RequiresModule('privacy')]
    public function gdpr(): Response
    {
        $dataBreachReport = $this->reportService->getDataBreachReport();

        return $this->render('management_reports/gdpr.html.twig', [
            'report' => $dataBreachReport,
        ]);
    }

    #[Route('/gdpr/pdf', name: 'app_management_reports_gdpr_pdf', methods: ['GET']), RequiresModule('privacy')]
    public function gdprPdf(Request $request): Response
    {
        $dataBreachReport = $this->reportService->getDataBreachReport();

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/gdpr_pdf.html.twig', [
                'report' => $dataBreachReport,
                'generated_at' => new DateTime(),
                'version' => (new DateTime())->format('Y.m.d'),
            ])
        );

        return $this->pdfDownload($pdf, 'data_breach_report_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== BOARD ONE-PAGER =====================

    #[Route('/board-one-pager/pdf', name: 'app_reports_board_one_pager_pdf', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::BOARD_ONE_PAGER)]
    public function boardOnePagerPdf(Request $request): Response
    {
        // Gather data from existing services
        $kpis = $this->kpiCatalog->managementKpis();
        $boardData = $this->roleDashboardService->getBoardDashboard();

        // Top 5 risks sorted by inherent risk level
        $tenant = $this->security->getUser()?->getTenant();
        $allRisks = $tenant ? $this->riskRepository->findByTenant($tenant) : [];
        usort($allRisks, fn ($a, $b) => $b->getInherentRiskLevel() - $a->getInherentRiskLevel());
        $topRiskEntities = array_slice($allRisks, 0, 5);

        // Convert to arrays with 'level' key for template compatibility
        $topRisks = [];
        foreach ($topRiskEntities as $risk) {
            $score = $risk->getInherentRiskLevel();
            $level = ucfirst(\App\Risk\RiskMatrixThresholds::classify($score, $risk->getTenant()));
            $topRisks[] = [
                'title' => $risk->getTitle(),
                'level' => $level,
                'score' => $score,
            ];
        }

        // Framework compliance from ComplianceAnalyticsService
        $frameworkCompliance = [];
        $comparison = $this->complianceAnalyticsService->getFrameworkComparison();
        foreach ($comparison['frameworks'] ?? [] as $fw) {
            $frameworkCompliance[] = [
                'name' => $fw['name'],
                'percentage' => round($fw['compliance_percentage'] ?? 0),
            ];
        }

        $request->getSession()->save();

        $generatedAt = new DateTime();
        $locale = $this->resolvePdfLocale($request);

        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('reports/board_one_pager.html.twig', [
                'board_data' => $boardData,
                'kpis' => $kpis,
                'top_risks' => $topRisks,
                'framework_compliance' => $frameworkCompliance,
                'prepared_by' => $this->security->getUser()?->getFullName() ?? 'System',
                'generated_at' => $generatedAt,
            ], [
                'classification' => 'CONFIDENTIAL',
            ])
        );

        return $this->pdfDownload($pdf, 'board-one-pager_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== CERTIFICATION READINESS =====================

    #[Route('/certification-readiness', name: 'app_management_reports_cert_readiness', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::CERTIFICATION_READINESS)]
    public function certificationReadiness(): Response
    {
        $data = $this->certificationReadiness->build();

        return $this->render('management_reports/certification_readiness.html.twig', $data);
    }

    #[Route('/certification-readiness/pdf', name: 'app_management_reports_cert_readiness_pdf', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::CERTIFICATION_READINESS)]
    public function certificationReadinessPdf(Request $request): Response
    {
        $data = $this->certificationReadiness->build();
        $data['generated_at'] = new DateTime();
        $data['version'] = (new DateTime())->format('Y.m.d');

        $request->getSession()->save();

        $locale = $this->resolvePdfLocale($request);
        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf(
                'management_reports/certification_readiness_pdf.html.twig',
                $data,
                ['classification' => 'CONFIDENTIAL']
            )
        );

        return $this->pdfDownload($pdf, 'certification_readiness_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }


    // ===================== BCM EXCEL EXPORT =====================

    #[Route('/bcm/excel', name: 'app_management_reports_bcm_excel', methods: ['GET']), RequiresModule('bcm')]
    public function bcmExcel(Request $request): Response
    {
        $bcmReport = $this->reportService->getBCMReport();

        $request->getSession()->save();

        // BC Plans sheet
        $headers = ['ID', 'Name', 'Status', 'Last Review', 'Next Review'];
        $data = [];

        foreach ($bcmReport['bc_plans']['plans'] as $plan) {
            $data[] = [
                $plan->getId(),
                $plan->getName(),
                $plan->getStatus(),
                $plan->getLastReviewDate() ? $plan->getLastReviewDate()->format('Y-m-d') : '-',
                $plan->getNextReviewDate() ? $plan->getNextReviewDate()->format('Y-m-d') : '-',
            ];
        }

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'BC Plans');

        // Exercises sheet
        $exerciseSheet = $spreadsheet->createSheet();
        $exerciseSheet->setTitle('BC Exercises');
        $exerciseHeaders = ['ID', 'Name', 'Type', 'Date', 'Status', 'Results'];
        $col = 'A';
        foreach ($exerciseHeaders as $header) {
            $exerciseSheet->setCellValue($col . '1', $header);
            $exerciseSheet->getStyle($col . '1')->getFont()->setBold(true);
            $exerciseSheet->getColumnDimension($col)->setAutoSize(true);
            $col = str_increment($col);
        }

        $row = 2;
        foreach ($bcmReport['exercises']['exercises'] as $exercise) {
            $exerciseSheet->setCellValue('A' . $row, $exercise->getId());
            $exerciseSheet->setCellValue('B' . $row, \App\Util\CsvSanitizer::sanitize($exercise->getName()));
            $exerciseSheet->setCellValue('C' . $row, \App\Util\CsvSanitizer::sanitize($exercise->getExerciseType()));
            $exerciseSheet->setCellValue('D' . $row, $exercise->getExerciseDate() ? $exercise->getExerciseDate()->format('Y-m-d') : '-');
            $exerciseSheet->setCellValue('E' . $row, \App\Util\CsvSanitizer::sanitize($exercise->getStatus()));
            $exerciseSheet->setCellValue('F' . $row, \App\Util\CsvSanitizer::sanitize(substr((string) ($exercise->getResults() ?: '-'), 0, 100)));
            $row++;
        }

        // Summary sheet
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $summarySheet->setCellValue('A1', 'BCM Report Summary');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $r = 3;
        $summarySheet->setCellValue('A' . $r, 'Total BC Plans:');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['bc_plans']['total']);
        $summarySheet->setCellValue('A' . $r, 'Active Plans:');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['bc_plans']['active']);
        $summarySheet->setCellValue('A' . $r, 'Total Exercises:');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['exercises']['total']);
        $summarySheet->setCellValue('A' . $r, 'Exercises (Last 12 Months):');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['exercises']['last_12_months']);
        $summarySheet->setCellValue('A' . $r, 'Total Business Processes:');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['business_processes']['total']);
        $summarySheet->setCellValue('A' . $r, 'Critical Processes:');
        $summarySheet->setCellValue('B' . $r++, $bcmReport['business_processes']['critical']);

        $spreadsheet->setActiveSheetIndex(0);
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'bcm_report_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== COMPLIANCE EXCEL EXPORT =====================

    #[Route('/compliance/excel', name: 'app_management_reports_compliance_excel', methods: ['GET']), RequiresModule('compliance')]
    public function complianceExcel(Request $request): Response
    {
        $complianceReport = $this->reportService->getComplianceStatusReport();

        $request->getSession()->save();

        // Frameworks sheet
        $headers = ['Name', 'Code', 'Active'];
        $data = [];

        foreach ($complianceReport['frameworks'] as $framework) {
            $data[] = [
                $framework['name'],
                $framework['code'],
                $framework['active'] ? 'Yes' : 'No',
            ];
        }

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'Compliance Frameworks');

        // Summary sheet. @csv-sanitize-exempt: counters and fixed labels only
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $summarySheet->setCellValue('A1', 'Compliance Status Summary');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $r = 3;
        $summarySheet->setCellValue('A' . $r, 'Overall Compliance:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['overall_compliance'] . '%');
        $summarySheet->setCellValue('A' . $r, 'Total Controls:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['controls']['total']);
        $summarySheet->setCellValue('A' . $r, 'Applicable Controls:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['controls']['applicable']);
        $summarySheet->setCellValue('A' . $r, 'Implemented Controls:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['controls']['implemented']);
        $summarySheet->setCellValue('A' . $r, 'Not Applicable:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['controls']['not_applicable']);
        $summarySheet->setCellValue('A' . $r, 'Active Frameworks:');
        $summarySheet->setCellValue('B' . $r++, $complianceReport['active_frameworks']);

        $spreadsheet->setActiveSheetIndex(0);
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'compliance_status_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== AUDIT EXCEL EXPORT =====================

    #[Route('/audit/excel', name: 'app_management_reports_audit_excel', methods: ['GET']), RequiresModule('audits')]
    public function auditExcel(Request $request): Response
    {
        $auditReport = $this->reportService->getAuditManagementReport();

        $request->getSession()->save();

        // Summary sheet as main data
        $headers = ['Metric', 'Value'];
        $data = [
            ['Total Audits', $auditReport['audits']['total']],
            ['Audits With Activity This Year', $auditReport['audits']['with_activity_this_year']],
            ['Planned', $auditReport['audits']['by_status']['planned']],
            ['In Progress', $auditReport['audits']['by_status']['in_progress']],
            ['Completed', $auditReport['audits']['by_status']['completed']],
            ['Cancelled', $auditReport['audits']['by_status']['cancelled']],
            ['Total Management Reviews', $auditReport['management_reviews']['total']],
            ['Management Reviews This Year', $auditReport['management_reviews']['this_year']],
        ];

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'Audit Summary');

        $spreadsheet->setActiveSheetIndex(0);
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'audit_report_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== GDPR EXCEL EXPORT =====================

    #[Route('/gdpr/excel', name: 'app_management_reports_gdpr_excel', methods: ['GET']), RequiresModule('privacy')]
    public function gdprExcel(Request $request): Response
    {
        $dataBreachReport = $this->reportService->getDataBreachReport();

        $request->getSession()->save();

        $headers = ['ID', 'Title', 'Severity', 'Status'];
        $data = [];

        foreach ($dataBreachReport['breaches'] as $breach) {
            $data[] = [
                $breach->getId(),
                $breach->getTitle(),
                $breach->getSeverity() ?? 'medium',
                $breach->getStatus(),
            ];
        }

        $spreadsheet = $this->excelExportService->exportArray($data, $headers, 'Data Breaches');

        // Summary sheet. @csv-sanitize-exempt: counters and fixed labels only
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $summarySheet->setCellValue('A1', 'GDPR Data Breach Summary');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $r = 3;
        $summarySheet->setCellValue('A' . $r, 'Total Breaches:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['total_breaches']);
        $summarySheet->setCellValue('A' . $r, 'This Year:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['this_year']);
        $summarySheet->setCellValue('A' . $r, 'Critical:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['by_severity']['critical']);
        $summarySheet->setCellValue('A' . $r, 'High:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['by_severity']['high']);
        $summarySheet->setCellValue('A' . $r, 'Medium:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['by_severity']['medium']);
        $summarySheet->setCellValue('A' . $r, 'Low:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['by_severity']['low']);
        $summarySheet->setCellValue('A' . $r, 'Notified:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['notification_status']['notified']);
        $summarySheet->setCellValue('A' . $r, 'Pending Notification:');
        $summarySheet->setCellValue('B' . $r++, $dataBreachReport['notification_status']['pending']);

        $spreadsheet->setActiveSheetIndex(0);
        $excel = $this->excelExportService->generateExcel($spreadsheet);

        return $this->excelDownload($excel, 'data_breach_report_' . date('Y-m-d') . '.xlsx');
    }

    // ===================== MANAGEMENT REVIEW OUTPUT (ISO 27001 Clause 9.3) =====================

    /**
     * Generate Management Review Output PDF per ISO 27001:2022 Clause 9.3
     *
     * Aggregates inputs from all ISMS domains into a structured management review output:
     * - Status of actions from previous reviews
     * - Changes in internal/external issues
     * - Performance information (KPIs, nonconformities, audit results, objectives)
     * - Feedback from interested parties
     * - Risk assessment/treatment results
     * - Decisions: improvement opportunities, ISMS changes, resource needs
     */
    #[Route('/review-output/pdf', name: 'app_management_reports_review_output_pdf', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::REVIEW_OUTPUT)]
    public function reviewOutputPdf(Request $request): Response
    {
        $locale = $this->resolvePdfLocale($request);
        $reviewData = $this->reportService->getManagementReviewReport($locale);

        $request->getSession()->save();

        $generatedAt = new DateTime();

        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/review_output_pdf.html.twig', [
                'generated_at' => $generatedAt,
                'executive_data' => $reviewData['executive_data'],
                'risk_data' => $reviewData['risk_data'],
                'audit_data' => $reviewData['audit_data'],
                'compliance_data' => $reviewData['compliance_data'],
                'kpi_summary' => $reviewData['kpi_summary'],
                'treatment_data' => $reviewData['treatment_data'],
            ])
        );

        return $this->pdfDownload($pdf, 'management_review_output_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== QUARTERLY TREND COMPARISON =====================

    /**
     * Display quarterly trend comparison report (HTML version)
     *
     * Shows period-over-period comparison of key ISMS metrics using KPI snapshot data.
     * Compares current quarter against previous quarter with delta indicators.
     */
    #[Route('/quarterly-trend', name: 'app_management_reports_quarterly_trend', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::QUARTERLY_TREND)]
    public function quarterlyTrend(): Response
    {
        $metrics = $this->trendMetrics->build();

        return $this->render('management_reports/quarterly_trend.html.twig', [
            'metrics' => $metrics['metrics'],
            'has_historical_data' => $metrics['has_historical_data'],
        ]);
    }

    /**
     * Generate quarterly trend comparison PDF report
     */
    #[Route('/quarterly-trend/pdf', name: 'app_management_reports_quarterly_trend_pdf', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::QUARTERLY_TREND)]
    public function quarterlyTrendPdf(Request $request): Response
    {
        $metrics = $this->trendMetrics->build();

        $request->getSession()->save();

        $generatedAt = new DateTime();
        $locale = $this->resolvePdfLocale($request);

        $pdf = $this->localeSwitcher->runWithLocale(
            $locale,
            fn () => $this->pdfExportService->generatePdf('management_reports/quarterly_trend_pdf.html.twig', [
                'metrics' => $metrics['metrics'],
                'has_historical_data' => $metrics['has_historical_data'],
                'generated_at' => $generatedAt,
            ])
        );

        return $this->pdfDownload($pdf, 'quarterly_trend_' . $locale . '_' . date('Y-m-d') . '.pdf');
    }

    // ===================== EVIDENCE PACKAGE (ZIP) =====================

    #[Route('/evidence-package', name: 'app_management_reports_evidence_package', methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\ReportAccessVoter::EVIDENCE_PACKAGE)]
    public function evidencePackage(Request $request): Response
    {
        $request->getSession()->save();

        $zipFilename = 'isms-evidence-package-' . date('Y-m-d') . '.zip';
        $tempFile = tempnam(sys_get_temp_dir(), 'evidence_');

        $zip = new \ZipArchive();
        if ($zip->open($tempFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create ZIP archive');
        }

        $generatedAt = new DateTime();
        $version = $generatedAt->format('Y.m.d');

        // Generate each report as PDF and add to ZIP
        $reports = $this->evidenceReports->generate($generatedAt, $version);

        foreach ($reports as $filename => $pdfContent) {
            $zip->addFromString($filename, $pdfContent);
        }

        $zip->close();

        $response = new BinaryFileResponse($tempFile);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $zipFilename);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    // ===================== HELPER METHODS =====================
    private function pdfDownload(string $pdf, string $filename): Response
    {
        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function excelDownload(string $excel, string $filename): Response
    {
        return new Response($excel, Response::HTTP_OK, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }


    /**
     * Parse date range from request query parameters
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable} [from, to]
     */
    private function parseDateRange(Request $request): array
    {
        $from = null;
        $to = null;

        $fromStr = $request->query->get('from');
        $toStr = $request->query->get('to');

        if ($fromStr) {
            $from = \App\Util\InputDate::parse($fromStr)?->setTime(0, 0, 0);
        }

        if ($toStr) {
            $to = \App\Util\InputDate::parse($toStr)?->setTime(23, 59, 59);
        }

        return [$from, $to];
    }



}
