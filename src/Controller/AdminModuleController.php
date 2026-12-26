<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\LocalizedFlashTrait;
use Symfony\Component\Yaml\Yaml;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\AuditLogger;
use App\Service\DataImportService;
use App\Service\ModuleConfigurationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Admin wrapper for Module Management.
 *
 * Role-Scope: class-level {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT}
 *. Tenant admins activate / deactivate
 * modules for their own tenant; SUPER_ADMIN passes through transparently.
 * Existing method-level `MODULE_VIEW`/`MODULE_MANAGE` permission attributes
 * remain authoritative for read vs. write granularity.
 */
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
class AdminModuleController extends AbstractController
{
    use LocalizedFlashTrait;

    public function __construct(
        private readonly ModuleConfigurationService $moduleConfigurationService,
        private readonly DataImportService $dataImportService,
        private readonly TranslatorInterface $translator,
        private readonly \App\Service\TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * Switching a module on or off changes which norm duties, fields and pages exist for the
     * organisation — an ISMS change that belongs in the audit trail (ISO 27001 6.3, 7.5.3).
     *
     * @param list<string> $modules
     */
    private function logModuleChange(string $action, string $moduleKey, array $modules, bool $active): void
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $this->auditLogger->logCustom(
            $action,
            'Module',
            null,
            ['module' => $moduleKey, 'active' => !$active],
            ['module' => $moduleKey, 'active' => $active, 'modules' => $modules, 'tenant_id' => $tenant?->getId()],
            sprintf('Module %s %s', $moduleKey, $active ? 'activated' : 'deactivated'),
        );
    }

    protected function getFlashDomain(): string
    {
        return 'admin';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }
    /**
     * Module Overview - Admin Panel
     */
    #[Route('/admin/modules', name: 'admin_modules_index', methods: ['GET'])]
    #[IsGranted('MODULE_VIEW')]
    public function index(): Response
    {
        $allModules = $this->moduleConfigurationService->getAllModules();
        $activeModules = $this->moduleConfigurationService->getActiveModules();
        $statistics = $this->moduleConfigurationService->getStatistics();
        $dependencyGraph = $this->moduleConfigurationService->getDependencyGraph();

        return $this->render('admin/modules/index.html.twig', [
            'all_modules' => $allModules,
            'active_modules' => $activeModules,
            // Modules are tenant-scoped — say whose selection is being edited and
            // whether it still follows the instance default.
            'module_scope_tenant' => $this->tenantContext->getCurrentTenant()?->getName(),
            'module_scope_inherited' => !$this->moduleConfigurationService->hasTenantOverride(),
            'statistics' => $statistics,
            'dependency_graph' => $dependencyGraph,
        ]);
    }
    #[Route('/admin/modules/dependency-graph', name: 'admin_modules_graph', methods: ['GET'])]
    #[IsGranted('MODULE_VIEW')]
    public function dependencyGraph(): Response
    {
        $dependencyGraph = $this->moduleConfigurationService->getDependencyGraph();
        $activeModules = $this->moduleConfigurationService->getActiveModules();

        return $this->render('admin/modules/graph.html.twig', [
            'dependency_graph' => $dependencyGraph,
            'active_modules' => $activeModules,
        ]);
    }
    /**
     * Module Activation
     */
    #[Route('/admin/modules/{moduleKey}/activate', name: 'admin_modules_activate', methods: ['POST'])]
    #[IsGranted('MODULE_MANAGE')]
    public function activate(string $moduleKey, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('module_activate_' . $moduleKey, $request->request->getString('_token'))) {
            $this->flashError('admin.module.error.invalid_csrf');
            return $this->redirectToRoute('admin_modules_index');
        }

        $result = $this->moduleConfigurationService->activateModule($moduleKey);

        if ($result['success']) {
            $this->logModuleChange('module.activated', $moduleKey, array_values(array_map('strval', $result['added_modules'] ?? [$moduleKey])), true);
            $this->addFlash('success', $result['message']);

            // Show added dependencies
            foreach ($result['added_modules'] ?? [] as $addedKey) {
                $module = $this->moduleConfigurationService->getModule($addedKey);
                if ($module && $addedKey !== $moduleKey) {
                    $this->addFlash('info', $this->translator->trans('module.info.added_as_dependency', ['name' => $module['name']], 'messages'));
                }
            }
        } else {
            $this->addFlash('error', $result['error']);
        }

        return $this->redirectToRoute('admin_modules_index');
    }
    /**
     * Module Deactivation
     */
    #[Route('/admin/modules/{moduleKey}/deactivate', name: 'admin_modules_deactivate', methods: ['POST'])]
    #[IsGranted('MODULE_MANAGE')]
    public function deactivate(string $moduleKey, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('module_deactivate_' . $moduleKey, $request->request->getString('_token'))) {
            $this->flashError('admin.module.error.invalid_csrf');
            return $this->redirectToRoute('admin_modules_index');
        }

        $result = $this->moduleConfigurationService->deactivateModule($moduleKey);

        if ($result['success']) {
            $this->logModuleChange('module.deactivated', $moduleKey, [$moduleKey], false);
            $this->addFlash('success', $result['message']);
        } else {
            $this->addFlash('error', $result['error']);

            if (isset($result['dependents'])) {
                // @flash-domain-fallback-ok: 3-arg trans with explicit 'messages' domain — gate regex false-positive on nested array literal
                $this->addFlash('warning', $this->translator->trans('module.warning.disable_dependents_first', ['dependents' => implode(', ', $result['dependents'])], 'messages'));
            }
        }

        return $this->redirectToRoute('admin_modules_index');
    }
    /**
     * Module Details
     */
    #[Route('/admin/modules/{moduleKey}/details', name: 'admin_modules_details', methods: ['GET'])]
    #[IsGranted('MODULE_VIEW')]
    public function details(string $moduleKey): Response
    {
        $module = $this->moduleConfigurationService->getModule($moduleKey);

        if (!$module) {
            $this->addFlash('error', $this->translator->trans('module.error.not_found', [], 'messages'));
            return $this->redirectToRoute('admin_modules_index');
        }

        $isActive = $this->moduleConfigurationService->isModuleActive($moduleKey);
        $dependencyGraph = $this->moduleConfigurationService->getDependencyGraph();
        $moduleGraph = $dependencyGraph[$moduleKey] ?? null;

        // Get available sample data for this module
        $availableSampleData = array_filter($this->moduleConfigurationService->getSampleData(), function ($sampleData) use ($moduleKey) {
            return in_array($moduleKey, $sampleData['required_modules'] ?? []);
        });

        return $this->render('admin/modules/details.html.twig', [
            'module_key' => $moduleKey,
            'module' => $module,
            'is_active' => $isActive,
            'graph' => $moduleGraph,
            'sample_data' => $availableSampleData,
        ]);
    }
    /**
     * Import Module Sample Data
     */
    #[Route('/admin/modules/{moduleKey}/import-data', name: 'admin_modules_import_data', methods: ['POST'])]
    #[IsGranted('MODULE_MANAGE')]
    public function importData(string $moduleKey, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('module_import_' . $moduleKey, $request->request->getString('_token'))) {
            $this->flashError('admin.module.error.invalid_csrf');
            return $this->redirectToRoute('admin_modules_details', ['moduleKey' => $moduleKey]);
        }

        $module = $this->moduleConfigurationService->getModule($moduleKey);

        if (!$module) {
            $this->addFlash('error', $this->translator->trans('module.error.not_found', [], 'messages'));
            return $this->redirectToRoute('admin_modules_index');
        }

        if (!$this->moduleConfigurationService->isModuleActive($moduleKey)) {
            $this->addFlash('error', $this->translator->trans('module.error.not_active', [], 'messages'));
            return $this->redirectToRoute('admin_modules_details', ['moduleKey' => $moduleKey]);
        }

        // Get selected sample data
        $selectedSamples = $request->request->all('samples') ?? [];
        $activeModules = $this->moduleConfigurationService->getActiveModules();

        // Sample data belongs to the admin's own organisation, never to "the first" one.
        $currentTenant = $this->tenantContext->getCurrentTenant();
        if ($currentTenant === null) {
            $this->flashError('admin.industry_preset.error.tenant_required');
            return $this->redirectToRoute('admin_modules_details', ['moduleKey' => $moduleKey]);
        }
        $user = $this->getUser();
        $result = $this->dataImportService->importSampleData(
            $selectedSamples,
            $activeModules,
            $currentTenant,
            $user instanceof \App\Entity\User ? $user : null,
        );

        foreach ($result['results'] as $importResult) {
            if ($importResult['status'] === 'success') {
                $this->addFlash('success', $importResult['name'] . ': ' . $importResult['message']);
            } elseif ($importResult['status'] === 'error') {
                $this->addFlash('error', $importResult['name'] . ': ' . $importResult['message']);
            } elseif ($importResult['status'] === 'skipped') {
                $this->addFlash('warning', $importResult['name'] . ': ' . $importResult['message']);
            }
        }

        return $this->redirectToRoute('admin_modules_details', ['moduleKey' => $moduleKey]);
    }
    /**
     * Export Module Data
     */
    #[Route('/admin/modules/{moduleKey}/export', name: 'admin_modules_export', methods: ['GET'])]
    #[IsGranted('MODULE_VIEW')]
    public function export(string $moduleKey): Response
    {
        $result = $this->dataImportService->exportModuleData($moduleKey);

        if (!$result['success']) {
            $this->addFlash('error', $result['error']);
            return $this->redirectToRoute('admin_modules_details', ['moduleKey' => $moduleKey]);
        }

        // Create YAML download
        $yaml = Yaml::dump($result['data'], 6, 2);

        $response = new Response($yaml);
        $response->headers->set('Content-Type', 'application/x-yaml');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="module_%s_export_%s.yaml"', $moduleKey, date('Y-m-d')));

        return $response;
    }
}
