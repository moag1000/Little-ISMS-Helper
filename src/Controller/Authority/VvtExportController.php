<?php

declare(strict_types=1);

namespace App\Controller\Authority;

use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Repository\ProcessingActivityRepository;
use App\Service\AuditLogger;
use App\Service\Authority\VvtBfdiExporter;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * VvtExportController — BfDI-conformant export of the Record of Processing Activities.
 *
 * Exports the Verfahrensverzeichnis (Art. 30 DSGVO) in three formats:
 *  - XLSX (multi-tab BfDI-Muster workbook)
 *  - CSV  (BfDI column order, UTF-8 with BOM)
 *  - PDF  (BfDI layout via DomPDF / Twig)
 *
 * All downloads are logged via AuditLogger for compliance traceability.
 * Requires module 'privacy' + ROLE_DPO or ROLE_MANAGER — the same rule as the other
 * VVT exports (ProcessingActivityController) and the authority hub that links here.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/verfahrensverzeichnis/export', name: 'app_vvt_export_')]
#[IsGranted(new Expression(\App\Security\PrivacyExportAccess::RULE))]
final class VvtExportController extends AbstractController
{
    use ModuleGatedControllerTrait;

    public function __construct(
        private readonly VvtBfdiExporter $exporter,
        private readonly TenantContext $tenantContext,
        private readonly ProcessingActivityRepository $processingActivityRepository,
        private readonly AuditLogger $auditLogger,
        private readonly ModuleConfigurationService $moduleService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // ─── XLSX Download ────────────────────────────────────────────────────────

    #[Route('/xlsx', name: 'xlsx', methods: ['GET'])]
    public function xlsx(): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        if ($this->processingActivityRepository->findActiveByTenant($tenant) === []) {
            return $this->renderNoActivities();
        }

        $spreadsheet = $this->exporter->exportXlsx($tenant);

        $this->auditLogger->logExport(
            'VVT-BfDI',
            null,
            sprintf('Verfahrensverzeichnis exported as XLSX by %s', $this->getUser()?->getUserIdentifier() ?? 'unknown'),
        );

        $filename = sprintf(
            'VVT-BfDI-%s-%s.xlsx',
            preg_replace('/[^a-z0-9]+/i', '-', $tenant->getName() ?? 'export'),
            (new \DateTimeImmutable())->format('Ymd'),
        );

        $response = new StreamedResponse(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $filename));
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    // ─── CSV Download ─────────────────────────────────────────────────────────

    #[Route('/csv', name: 'csv', methods: ['GET'])]
    public function csv(): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        if ($this->processingActivityRepository->findActiveByTenant($tenant) === []) {
            return $this->renderNoActivities();
        }

        $csvContent = $this->exporter->exportCsv($tenant);

        $this->auditLogger->logExport(
            'VVT-BfDI',
            null,
            sprintf('Verfahrensverzeichnis exported as CSV by %s', $this->getUser()?->getUserIdentifier() ?? 'unknown'),
        );

        $filename = sprintf(
            'VVT-BfDI-%s-%s.csv',
            preg_replace('/[^a-z0-9]+/i', '-', $tenant->getName() ?? 'export'),
            (new \DateTimeImmutable())->format('Ymd'),
        );

        $response = new Response($csvContent);
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $filename));
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');

        return $response;
    }

    // ─── PDF Download ─────────────────────────────────────────────────────────

    #[Route('/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        if ($this->processingActivityRepository->findActiveByTenant($tenant) === []) {
            return $this->renderNoActivities();
        }

        $pdfContent = $this->exporter->exportPdf($tenant);

        $this->auditLogger->logExport(
            'VVT-BfDI',
            null,
            sprintf('Verfahrensverzeichnis exported as PDF by %s', $this->getUser()?->getUserIdentifier() ?? 'unknown'),
        );

        $filename = sprintf(
            'VVT-BfDI-%s-%s.pdf',
            preg_replace('/[^a-z0-9]+/i', '-', $tenant->getName() ?? 'export'),
            (new \DateTimeImmutable())->format('Ymd'),
        );

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $filename));
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');

        return $response;
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    /**
     * "Nothing recorded yet" is a state, not an error (#1670): the notice with the link to the creation form,
     * status 200 — a new organisation clicking the menu entry must not land on an error page.
     */
    private function renderNoActivities(): Response
    {
        return $this->render('authority/vvt_export_no_activities.html.twig', [], new Response());
    }
}
