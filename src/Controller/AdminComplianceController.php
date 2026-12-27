<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;
use App\Security\Voter\GlobalCatalogueVoter;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\AuditLogger;
use App\Service\ComplianceFrameworkLoaderService;
use App\Service\Compliance\Fulfillment\FulfillmentRuleEngine;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

/**
 * Admin wrapper for Compliance Framework Management
 * Integrates existing compliance framework functionality into admin panel.
 *
 * Role-Scope: class-level {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT}
 *. Existing method-level
 * `COMPLIANCE_VIEW`/`COMPLIANCE_MANAGE` permission attributes remain in force
 * and are evaluated on top of the class-level guard.
 */
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
#[RequiresModule('compliance')]
class AdminComplianceController extends AbstractController
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly ComplianceFrameworkLoaderService $complianceFrameworkLoaderService,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly ModuleConfigurationService $moduleConfigurationService,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly FulfillmentRuleEngine $fulfillmentRuleEngine,
        private readonly TenantContext $tenantContext,
        private readonly \Symfony\Contracts\Translation\TranslatorInterface $translator,
    ) {
    }
    /**
     * Compliance Framework Management Overview
     */
    #[Route('/admin/compliance', name: 'admin_compliance_index', methods: ['GET'])]
    #[IsGranted('COMPLIANCE_VIEW')]
    public function index(): Response
    {
        $availableFrameworks = $this->complianceFrameworkLoaderService->getAvailableFrameworks();
        $statistics = $this->complianceFrameworkLoaderService->getFrameworkStatistics();

        $allModules = $this->moduleConfigurationService->getAllModules();
        $activeModules = $this->moduleConfigurationService->getActiveModules();

        return $this->render('admin/compliance/index.html.twig', [
            'available_frameworks' => $availableFrameworks,
            'statistics' => $statistics,
            'all_modules' => $allModules,
            'active_modules' => $activeModules,
        ]);
    }
    /**
     * Load/Activate a Compliance Framework
     */
    #[Route('/admin/compliance/frameworks/load/{code}', name: 'admin_compliance_load_framework', methods: ['POST'])]
    #[IsGranted('COMPLIANCE_MANAGE')]
    // A loaded catalogue (requirements, mappings) is shared by every organisation of the instance.
    #[IsGranted(GlobalCatalogueVoter::WRITE)]
    public function loadFramework(string $code, Request $request): JsonResponse
    {
        // Validate CSRF token
        $token = $request->headers->get('X-CSRF-Token');
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('load_framework', $token))) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->translator->trans('common.csrf_invalid', [], 'messages')
            ], Response::HTTP_FORBIDDEN);
        }

        $result = $this->complianceFrameworkLoaderService->loadFramework($code);

        if ($result['success']) {
            $this->addFlash('success', $result['message']);
        } else {
            $this->addFlash('error', $result['message']);
        }

        return new JsonResponse($result);
    }
    /**
     * Get Available Frameworks (API)
     */
    #[Route('/admin/compliance/frameworks/available', name: 'admin_compliance_available_frameworks', methods: ['GET'])]
    #[IsGranted('COMPLIANCE_VIEW')]
    public function getAvailableFrameworks(): JsonResponse
    {
        $frameworks = $this->complianceFrameworkLoaderService->getAvailableFrameworks();
        $statistics = $this->complianceFrameworkLoaderService->getFrameworkStatistics();

        return new JsonResponse([
            'complianceFrameworks' => $frameworks,
            'statistics' => $statistics,
        ]);
    }
    /**
     * Delete a Compliance Framework
     */
    #[Route('/admin/compliance/frameworks/delete/{code}', name: 'admin_compliance_delete_framework', methods: ['POST'])]
    #[IsGranted('COMPLIANCE_MANAGE')]
    // The cascade removes requirements, mappings and fulfilment of EVERY organisation.
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function deleteFramework(string $code, Request $request): JsonResponse
    {
        // Validate CSRF token
        $token = $request->headers->get('X-CSRF-Token');
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('delete_framework', $token))) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->translator->trans('common.csrf_invalid', [], 'messages')
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            // Find the framework by code
            $framework = $this->complianceFrameworkRepository->findOneBy(['code' => $code]);

            if (!$framework) {
                return new JsonResponse([
                    'success' => false,
                    'message' => $this->translator->trans('json_response.framework_not_found', [], 'messages')
                ], Response::HTTP_NOT_FOUND);
            }

            $frameworkName = $framework->getName();
            $frameworkId = $framework->getId();

            // Delete framework (cascade deletes requirements and mappings)
            $this->entityManager->remove($framework);
            $this->entityManager->flush();

            $this->auditLogger->logDelete(
                'ComplianceFramework',
                $frameworkId,
                ['code' => $code, 'name' => $frameworkName],
                sprintf('Compliance framework "%s" deleted via admin panel', $frameworkName),
            );

            $this->addFlash('success', $this->translator->trans('json_response.framework_deleted', ['%name%' => $frameworkName], 'messages'));

            return new JsonResponse([
                'success' => true,
                'message' => $this->translator->trans('json_response.framework_deleted', ['%name%' => $frameworkName], 'messages')
            ]);

        } catch (Throwable $e) {
            // \Throwable, not \Exception: an \Error (e.g. TypeError) must still
            // produce the JSON envelope the admin UI expects, never an HTML 500.
            $this->logger->error('Framework deletion error', [
                'code' => $code,
                'exception' => $e->getMessage(),
                'class' => $e::class,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            // Details stay in the log — no exception class / stack trace to the client.
            return new JsonResponse([
                'success' => false,
                'message' => $this->translator->trans('json_response.framework_delete_failed', [], 'messages'),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
    /**
     * Framework Statistics Dashboard
     */
    #[Route('/admin/compliance/statistics', name: 'admin_compliance_statistics', methods: ['GET'])]
    #[IsGranted('COMPLIANCE_VIEW')]
    public function statistics(): Response
    {
        $statistics = $this->complianceFrameworkLoaderService->getFrameworkStatistics();
        $tenant = $this->tenantContext->getCurrentTenant();
        $availableFrameworks = $this->complianceFrameworkLoaderService->getAvailableFrameworks();

        // Calculate compliance percentages per framework
        $complianceData = [];
        foreach ($availableFrameworks as $availableFramework) {
            if ($availableFramework['loaded']) {
                $dbFramework = $this->complianceFrameworkRepository->findOneBy(['code' => $availableFramework['code']]);
                if ($dbFramework) {
                    $requirements = $dbFramework->requirements;
                    $total = count($requirements);
                    $assessed = 0;
                    $compliant = 0;

                    foreach ($requirements as $requirement) {
                        // The organisation's controls behind the global requirement — not
                        // getMappedControls(), which holds every organisation's controls.
                        $controls = $tenant instanceof Tenant ? $this->fulfillmentRuleEngine->controlsFor($requirement, $tenant) : [];
                        if ($controls !== []) {
                            $assessed++;
                            // Check if at least one mapped control is implemented
                            foreach ($controls as $control) {
                                if ($control->getImplementationStatus() === 'implemented') {
                                    $compliant++;
                                    break;
                                }
                            }
                        }
                    }

                    $complianceData[] = [
                        'framework' => $availableFramework,
                        'total_requirements' => $total,
                        'assessed_requirements' => $assessed,
                        'compliant_requirements' => $compliant,
                        'compliance_percentage' => $total > 0 ? round(($compliant / $total) * 100, 2) : 0,
                    ];
                }
            }
        }

        return $this->render('admin/compliance/statistics.html.twig', [
            'statistics' => $statistics,
            'compliance_data' => $complianceData,
        ]);
    }
}
