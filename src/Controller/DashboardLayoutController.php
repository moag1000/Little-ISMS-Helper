<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\Security\Core\User\UserInterface;
use App\Entity\Tenant;
use App\Repository\DashboardLayoutRepository;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class DashboardLayoutController extends AbstractController
{
    /** CSRF id for layout writes; dashboard_customizer_controller.js sends it as X-CSRF-Token. */
    public const int MAX_LAYOUT_BYTES = 64 * 1024;
    public const int MAX_LAYOUT_DEPTH = 8;

    public const string CSRF_ID = 'dashboard_layout';

    public function __construct(
        private readonly DashboardLayoutRepository $dashboardLayoutRepository,
        private readonly TenantContext $tenantContext
    ) {
    }

    /**
     * Get current user's dashboard layout configuration
     */
    // @get-write-ok: creates the person's own default layout row once, nothing a link could abuse
    #[Route('/dashboard-layout/config', name: 'app_dashboard_layout_get', methods: ['GET'])]
    public function getLayout(): JsonResponse
    {
        $user = $this->getUser();
        $tenant = $this->tenantContext->getCurrentTenant();

        if (!$user instanceof UserInterface || !$tenant instanceof Tenant) {
            return $this->json(['error' => 'User or tenant not found'], Response::HTTP_UNAUTHORIZED);
        }

        $dashboardLayout = $this->dashboardLayoutRepository->findOrCreateForUser($user, $tenant);

        return $this->json([
            'success' => true,
            'layout' => $dashboardLayout->getLayoutConfig(),
            'updated_at' => $dashboardLayout->getUpdatedAt()->format('c'),
        ]);
    }

    /**
     * Save dashboard layout configuration
     */
    #[Route('/dashboard-layout/config', name: 'app_dashboard_layout_save', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF_ID, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function saveLayout(Request $request): JsonResponse
    {
        $user = $this->getUser();
        $tenant = $this->tenantContext->getCurrentTenant();

        if (!$user instanceof UserInterface || !$tenant instanceof Tenant) {
            return $this->json(['error' => 'User or tenant not found'], Response::HTTP_UNAUTHORIZED);
        }

        $data = self::decodeBounded($request);

        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON data'], Response::HTTP_BAD_REQUEST);
        }

        $dashboardLayout = $this->dashboardLayoutRepository->findOrCreateForUser($user, $tenant);
        $dashboardLayout->setLayoutConfig($data);

        $this->dashboardLayoutRepository->saveLayout($dashboardLayout);

        return $this->json([
            'success' => true,
            'message' => 'Dashboard layout saved successfully',
            'updated_at' => $dashboardLayout->getUpdatedAt()->format('c'),
        ]);
    }

    /**
     * Reset dashboard to defaults
     */
    #[Route('/dashboard-layout/reset', name: 'app_dashboard_layout_reset', methods: ['POST'])]
    #[IsCsrfTokenValid(self::CSRF_ID, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function resetLayout(): JsonResponse
    {
        $user = $this->getUser();
        $tenant = $this->tenantContext->getCurrentTenant();

        if (!$user instanceof UserInterface || !$tenant instanceof Tenant) {
            return $this->json(['error' => 'User or tenant not found'], Response::HTTP_UNAUTHORIZED);
        }

        $dashboardLayout = $this->dashboardLayoutRepository->resetToDefaults($user, $tenant);

        return $this->json([
            'success' => true,
            'message' => 'Dashboard reset to defaults',
            'layout' => $dashboardLayout->getLayoutConfig(),
        ]);
    }

    /**
     * Update single widget configuration
     */
    #[Route('/dashboard-layout/widget/{widgetId}', name: 'app_dashboard_widget_update', methods: ['PATCH'])]
    #[IsCsrfTokenValid(self::CSRF_ID, tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function updateWidget(string $widgetId, Request $request): JsonResponse
    {
        $user = $this->getUser();
        $tenant = $this->tenantContext->getCurrentTenant();

        if (!$user instanceof UserInterface || !$tenant instanceof Tenant) {
            return $this->json(['error' => 'User or tenant not found'], Response::HTTP_UNAUTHORIZED);
        }

        $data = self::decodeBounded($request);

        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON data'], Response::HTTP_BAD_REQUEST);
        }

        $dashboardLayout = $this->dashboardLayoutRepository->findOrCreateForUser($user, $tenant);
        $dashboardLayout->updateWidgetConfig($widgetId, $data);

        $this->dashboardLayoutRepository->saveLayout($dashboardLayout);

        return $this->json([
            'success' => true,
            'message' => 'Widget configuration updated',
            'widget' => $dashboardLayout->getWidgetConfig($widgetId),
        ]);
    }

    /**
     * A layout is a few kilobytes of widget positions. Bigger or deeper bodies are refused
     * so one account cannot fill the table (S11).
     *
     * @return array<mixed>|null
     */
    private static function decodeBounded(Request $request): ?array
    {
        $content = $request->getContent();
        if (strlen($content) > self::MAX_LAYOUT_BYTES) {
            return null;
        }
        $data = json_decode($content, true, self::MAX_LAYOUT_DEPTH);

        return is_array($data) ? $data : null;
    }
}
