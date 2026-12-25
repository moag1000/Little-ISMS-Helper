<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Service\Compliance\Export\ComparisonExportService;
use App\Service\Compliance\Export\DataReuseExportService;
use App\Service\Compliance\Export\GapsExportService;
use App\Service\Compliance\Export\TransitiveExportService;
use App\Entity\ComplianceRequirement;
use App\Entity\Tenant;
use DateTime;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\ComplianceMappingRepository;
use App\Service\ComplianceAssessmentService;
use App\Service\ComplianceMappingService;
use App\Service\ComplianceRequirementFulfillmentService;
use App\Service\ExcelExportService;
use App\Service\PdfExportService;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Service\TenantContext;
use App\Twig\AppDateFormatExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Util\CsvSanitizer;

/**
 * Compliance exports (CSV, Excel, PDF): data reuse, gaps, transitive, comparison.
 * ROLE_USER + compliance module like the pages they come from (S16/B1, ExportRoutesGatedTest).
 */
#[IsGranted('ROLE_USER')]
#[RequiresModule('compliance')]
class ComplianceExportController extends AbstractController
{
    use LocalizedFlashTrait;

    public function __construct(
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly DataReuseExportService $dataReuseExport,
        private readonly GapsExportService $gapsExport,
        private readonly TransitiveExportService $transitiveExport,
        private readonly ComparisonExportService $comparisonExport,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'compliance';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator
            // @intentional-assertion: programmer-error guard for misconfigured DI — TranslatorInterface must be wired
            ?? throw new \RuntimeException('TranslatorInterface not injected — flash methods unavailable.');
    }

    // -------------------------------------------------------------------------
    // Data-Reuse Exports
    // -------------------------------------------------------------------------

    #[Route('/compliance/framework/{id}/data-reuse/export', name: 'app_compliance_export_reuse', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportDataReuse(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->dataReuseExport->csv($request, $framework);
    }

    #[Route('/compliance/framework/{id}/data-reuse/export/excel', name: 'app_compliance_export_reuse_excel', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportDataReuseExcel(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->dataReuseExport->excel($request, $framework);
    }

    #[Route('/compliance/framework/{id}/data-reuse/export/pdf', name: 'app_compliance_export_reuse_pdf', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportDataReusePdf(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->dataReuseExport->pdf($request, $framework);
    }

    // -------------------------------------------------------------------------
    // Gap Analysis Exports
    // -------------------------------------------------------------------------

    #[Route('/compliance/framework/{id}/gaps/export', name: 'app_compliance_export_gaps', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportGaps(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->gapsExport->csv($request, $framework);
    }

    #[Route('/compliance/framework/{id}/gaps/export/excel', name: 'app_compliance_export_gaps_excel', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportGapsExcel(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->gapsExport->excel($request, $framework);
    }

    #[Route('/compliance/framework/{id}/gaps/export/pdf', name: 'app_compliance_export_gaps_pdf', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportGapsPdf(Request $request, int $id): Response
    {
        $framework = $this->complianceFrameworkRepository->find($id);

        if (!$framework) {
            throw $this->createNotFoundException('Framework not found');
        }

        return $this->gapsExport->pdf($request, $framework);
    }

    // -------------------------------------------------------------------------
    // Transitive Compliance Exports
    // -------------------------------------------------------------------------

    #[Route('/compliance/export/transitive', name: 'app_compliance_export_transitive', methods: ['GET'])]
    public function exportTransitive(Request $request): Response
    {
        return $this->transitiveExport->csv($request);
    }

    #[Route('/compliance/export/transitive/excel', name: 'app_compliance_export_transitive_excel', methods: ['GET'])]
    public function exportTransitiveExcel(Request $request): Response
    {
        return $this->transitiveExport->excel($request);
    }

    #[Route('/compliance/export/transitive/pdf', name: 'app_compliance_export_transitive_pdf', methods: ['GET'])]
    public function exportTransitivePdf(Request $request): Response
    {
        return $this->transitiveExport->pdf($request);
    }

    // -------------------------------------------------------------------------
    // Framework Comparison Exports
    // -------------------------------------------------------------------------

    #[Route('/compliance/export/comparison', name: 'app_compliance_export_comparison', methods: ['GET'])]
    public function exportComparison(Request $request): Response
    {
        $framework1Id = $request->query->get('framework1');
        $framework2Id = $request->query->get('framework2');

        if (!$framework1Id || !$framework2Id) {
            $this->flashError('compliance.flash.error.select_two_frameworks');
            return $this->redirectToRoute('app_compliance_compare');
        }

        $framework1 = $this->complianceFrameworkRepository->find($framework1Id);
        $framework2 = $this->complianceFrameworkRepository->find($framework2Id);

        if (!$framework1 || !$framework2) {
            $this->flashError('compliance.flash.error.framework_not_found');
            return $this->redirectToRoute('app_compliance_compare');
        }

        return $this->comparisonExport->csv($request, $framework1, $framework2);
    }

    #[Route('/compliance/export/comparison/excel', name: 'app_compliance_export_comparison_excel', methods: ['GET'])]
    public function exportComparisonExcel(Request $request): Response
    {
        $framework1Id = $request->query->get('framework1');
        $framework2Id = $request->query->get('framework2');

        if (!$framework1Id || !$framework2Id) {
            $this->flashError('compliance.flash.error.select_two_frameworks');
            return $this->redirectToRoute('app_compliance_compare');
        }

        $framework1 = $this->complianceFrameworkRepository->find($framework1Id);
        $framework2 = $this->complianceFrameworkRepository->find($framework2Id);

        if (!$framework1 || !$framework2) {
            $this->flashError('compliance.flash.error.framework_not_found');
            return $this->redirectToRoute('app_compliance_compare');
        }

        return $this->comparisonExport->excel($request, $framework1, $framework2);
    }

    #[Route('/compliance/export/comparison/pdf', name: 'app_compliance_export_comparison_pdf', methods: ['GET'])]
    public function exportComparisonPdf(Request $request): Response
    {
        $framework1Id = $request->query->get('framework1');
        $framework2Id = $request->query->get('framework2');

        if (!$framework1Id || !$framework2Id) {
            $this->flashError('compliance.flash.error.select_two_frameworks');
            return $this->redirectToRoute('app_compliance_compare');
        }

        $framework1 = $this->complianceFrameworkRepository->find($framework1Id);
        $framework2 = $this->complianceFrameworkRepository->find($framework2Id);

        if (!$framework1 || !$framework2) {
            $this->flashError('compliance.flash.error.framework_not_found');
            return $this->redirectToRoute('app_compliance_compare');
        }

        return $this->comparisonExport->pdf($request, $framework1, $framework2);
    }
}
