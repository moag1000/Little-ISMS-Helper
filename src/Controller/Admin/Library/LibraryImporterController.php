<?php

declare(strict_types=1);

namespace App\Controller\Admin\Library;

use App\Repository\ComplianceFrameworkRepository;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\AuditLogger;
use App\Service\TenantContext;
use App\Service\Import\Mapper\TisaxRequirementMapper;
use App\Service\Tisax\TisaxCatalogueProvider;
use App\Service\Library\BsiKompendiumImporter;
use App\Service\Library\LibraryRoundtripService;
use App\Service\Library\VdaIsaImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Admin-only Library Import/Export controller.
 *
 * Routes:
 *  GET  /admin/library/import            — index: list available library YAMLs
 *  POST /admin/library/import            — run import (BSI or TISAX)
 *  GET  /admin/library/export/{id}/yaml  — download YAML export
 *  GET  /admin/library/export/{id}/csv   — download CSV export
 *
 * Module gate: 'compliance' module (existing — no new key needed).
 *
 * Authorization (Role-Scope Architecture, spec
 * `docs/superpowers/specs/2026-05-18-role-scope-architecture.md`):
 *  - Class-level {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT} as
 *    baseline (ROLE_ADMIN reads/imports for own tenant; SUPER_ADMIN
 *    passes transparently).
 *  - {@see import()} is `W global` per spec §3.1 — it writes global
 *    library frameworks (BSI / TISAX) that are shared across tenants —
 *    so the method-level guard is tightened to
 *    {@see TenantScopedAdminVoter::ADMIN_GLOBAL_OP} (SUPER_ADMIN only).
 */
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/library', name: 'admin_library_')]
class LibraryImporterController extends AbstractController
{
    /** Carries the import result across the POST → redirect boundary. */
    private const SESSION_IMPORT_RESULT = 'admin_library.import_result';

    public function __construct(
        private readonly BsiKompendiumImporter $bsiImporter,
        private readonly VdaIsaImporter $vdaImporter,
        private readonly LibraryRoundtripService $roundtripService,
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Overview: list available library YAMLs with last-import status.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $availableLibraries = $this->discoverAvailableLibraries();
        $importedFrameworks = $this->frameworkRepository->findBy([], ['code' => 'ASC']);

        $session = $request->getSession();
        $importResult = $session->get(self::SESSION_IMPORT_RESULT);
        $session->remove(self::SESSION_IMPORT_RESULT);

        return $this->render('admin/library/index.html.twig', [
            'available_libraries' => $availableLibraries,
            'imported_frameworks' => $importedFrameworks,
            'tisax_skeleton_only' => $this->vdaImporter->isSkeletonOnly(),
            'import_result' => is_array($importResult) ? $importResult : null,
        ]);
    }

    /**
     * Run a library import (BSI or TISAX).
     *
     * POST ?type=bsi   — imports bsi-it-grundschutz-2024.yaml
     * POST ?type=tisax     — imports vda-isa-tisax-v6.yaml
     * POST ?type=tisax2027 — imports vda-isa-tisax-2027.yaml
     *
     * Global op: writes global ComplianceFramework rows shared across all
     * tenants. Restricted to ROLE_SUPER_ADMIN per spec §3.1.
     */
    #[Route('/import', name: 'import', methods: ['POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function import(Request $request): Response
    {
        $type = $request->query->getString('type', 'bsi');

        if (!$this->isCsrfTokenValid('admin_library_import_' . $type, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        $stats = [];
        $frameworkCode = '';

        if ($type === 'tisax2027') {
            $stats = $this->vdaImporter->importDefault(TisaxCatalogueProvider::VERSION_ISA2027);
            $frameworkCode = 'TISAX-2027';
        } elseif ($type === 'tisax') {
            $stats = $this->vdaImporter->importDefault();
            $frameworkCode = TisaxRequirementMapper::FRAMEWORK_CODE; // 'TISAX' (canonical)
        } else {
            // Default: BSI
            $stats = $this->bsiImporter->importDefault();
            $frameworkCode = 'BSI-GRUNDSCHUTZ-2024';
        }

        $this->auditLogger->logCreate(
            'LibraryFramework',
            null,
            [
                'type' => $type,
                'framework_code' => $frameworkCode,
                'frameworks_created' => $stats['frameworks_created'],
                'frameworks_updated' => $stats['frameworks_updated'],
                'requirements_created' => $stats['requirements_created'],
                'requirements_updated' => $stats['requirements_updated'],
                'errors_count' => count($stats['errors']),
            ],
            AuditLogger::ACTION_LIBRARY_FRAMEWORK_IMPORTED,
        );

        // POST → Redirect: Turbo rejects a rendered response to a form submit
        // ("Form responses must redirect to another location"), so the result
        // panel was never shown — the import ran but the page stayed silent.
        // Stats travel through the session and are rendered once on the index.
        $request->getSession()->set(self::SESSION_IMPORT_RESULT, [
            'stats' => $stats,
            'type' => $type,
            'has_errors' => !empty($stats['errors']),
        ]);

        return $this->redirectToRoute('admin_library_index');
    }

    /**
     * Export a framework as YAML download.
     */
    #[Route('/export/{id}/yaml', name: 'export_yaml', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportYaml(int $id): Response
    {
        $framework = $this->frameworkRepository->find($id);

        if ($framework === null) {
            throw $this->createNotFoundException('Framework not found.');
        }

        $yaml = $this->roundtripService->exportYaml($framework, $this->tenantContext->getCurrentTenant());
        $filename = sprintf('framework_%s_%s.yaml', $framework->getCode(), date('Ymd'));

        // An export is a read: logged as one (R1: the audit entry used to say `create`, i.e. a write on a GET).
        $this->auditLogger->logExport(
            'LibraryFramework',
            $id,
            AuditLogger::ACTION_LIBRARY_FRAMEWORK_EXPORTED_YAML . ': ' . $framework->getCode(),
        );

        $response = new Response($yaml);
        $disposition = $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
        );
        $response->headers->set('Content-Disposition', $disposition);
        $response->headers->set('Content-Type', 'application/yaml');

        return $response;
    }

    /**
     * Export a framework as CSV download.
     */
    #[Route('/export/{id}/csv', name: 'export_csv', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportCsv(int $id): Response
    {
        $framework = $this->frameworkRepository->find($id);

        if ($framework === null) {
            throw $this->createNotFoundException('Framework not found.');
        }

        $csv = $this->roundtripService->exportCsv($framework, $this->tenantContext->getCurrentTenant());
        $filename = sprintf('framework_%s_%s.csv', $framework->getCode(), date('Ymd'));

        // An export is a read: logged as one (R1: the audit entry used to say `create`, i.e. a write on a GET).
        $this->auditLogger->logExport(
            'LibraryFramework',
            $id,
            AuditLogger::ACTION_LIBRARY_FRAMEWORK_EXPORTED_CSV . ': ' . $framework->getCode(),
        );

        $response = new Response($csv);
        $disposition = $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
        );
        $response->headers->set('Content-Disposition', $disposition);
        $response->headers->set('Content-Type', 'text/csv');

        return $response;
    }

    /**
     * Discover available library YAML files in fixtures/library/frameworks/.
     *
     * @return list<array{filename: string, path: string, type: string, code: string, label: string}>
     */
    private function discoverAvailableLibraries(): array
    {
        $dir = $this->projectDir . '/fixtures/library/frameworks';
        if (!is_dir($dir)) {
            return [];
        }

        $libraries = [];
        foreach (glob($dir . '/*.yaml') ?: [] as $path) {
            $filename = basename($path, '.yaml');

            if (str_contains($filename, '2027')) {
                // ISA 2027 is a separate, concurrently certifiable catalogue —
                // it must not be labelled or imported as the ISA 6 library.
                $type = 'tisax2027';
                $label = 'TISAX VDA ISA 2027';
                $code = 'TISAX-2027';
            } elseif (str_contains($filename, 'tisax') || str_contains($filename, 'vda')) {
                $type = 'tisax';
                $label = 'TISAX VDA ISA v6.0';
                $code = TisaxRequirementMapper::FRAMEWORK_CODE; // 'TISAX' (canonical)
            } elseif (str_contains($filename, 'bsi') && str_contains($filename, 'grundschutz')) {
                $type = 'bsi';
                $label = 'BSI IT-Grundschutz 2024';
                $code = 'BSI-GRUNDSCHUTZ-2024';
            } else {
                $type = 'unknown';
                $label = $filename;
                $code = strtoupper($filename);
            }

            $libraries[] = [
                'filename' => $filename,
                'path' => $path,
                'type' => $type,
                'code' => $code,
                'label' => $label,
            ];
        }

        return $libraries;
    }
}
