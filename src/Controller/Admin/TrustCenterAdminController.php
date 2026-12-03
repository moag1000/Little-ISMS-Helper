<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Tenant;
use App\Http\PublicUrlGenerator;
use App\Service\TenantContext;
use App\Service\TrustCenter\PostureSharing;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Trust-Center — admin UI for managing public compliance-posture sharing.
 *
 * ROLE_ADMIN-gated. Allows the tenant admin to:
 *  - Enable/disable public posture sharing (enabling issues a new link).
 *  - Regenerate the sharing token (invalidates the old URL immediately).
 *  - See the link once, right after it was issued (only its hash is stored),
 *    and extend its 365-day validity.
 *
 * The writes and their audit log live in {@see PostureSharing}.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/trust-center')]
#[IsGranted('ROLE_ADMIN')]
class TrustCenterAdminController extends AbstractController
{
    private const string NEW_LINK_SESSION_KEY = 'trust_center_new_link';

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PostureSharing $sharing,
        // Public address (DEFAULT_URI), never the request's Host header — App\Http\PublicUrlGenerator.
        #[Autowire(service: PublicUrlGenerator::class)]
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[Route('', name: 'admin_trust_center_settings', methods: ['GET'])]
    public function settings(Request $request): Response
    {
        $tenant = $this->requireTenant();

        // The link exists in clear text only right after it was issued (S37b, T18): the
        // database keeps its hash. Shown once, then gone.
        $publicUrl = $request->getSession()->remove(self::NEW_LINK_SESSION_KEY);

        return $this->render('admin/trust_center/settings.html.twig', [
            'tenant'    => $tenant,
            'publicUrl' => is_string($publicUrl) ? $publicUrl : null,
            'expired'   => $tenant->getPublicPostureToken() !== null && $tenant->isPublicPostureTokenExpired(),
        ]);
    }

    /** Enable public posture sharing: issues a new link (192-bit token, 365 days). */
    #[Route('/enable', name: 'admin_trust_center_enable', methods: ['POST'])]
    #[IsCsrfTokenValid('trust_center_enable')]
    public function enable(Request $request): Response
    {
        $this->rememberLink($request, $this->sharing->enable($this->requireTenant()));

        $this->addFlash('success', 'trust_center.admin.flash.enabled');
        return $this->redirectToRoute('admin_trust_center_settings');
    }

    /** Disable public posture sharing; the public page answers 404, enabling again issues a new link. */
    #[Route('/disable', name: 'admin_trust_center_disable', methods: ['POST'])]
    #[IsCsrfTokenValid('trust_center_disable')]
    public function disable(): Response
    {
        $this->sharing->disable($this->requireTenant());

        $this->addFlash('success', 'trust_center.admin.flash.disabled');
        return $this->redirectToRoute('admin_trust_center_settings');
    }

    /** Regenerate the sharing token, immediately invalidating the old public URL. */
    #[Route('/regenerate', name: 'admin_trust_center_regenerate', methods: ['POST'])]
    #[IsCsrfTokenValid('trust_center_regenerate')]
    public function regenerate(Request $request): Response
    {
        $this->rememberLink($request, $this->sharing->regenerate($this->requireTenant()));

        $this->addFlash('success', 'trust_center.admin.flash.token_regenerated');
        return $this->redirectToRoute('admin_trust_center_settings');
    }

    /** Extend the running link by another 365 days without changing it. */
    #[Route('/extend', name: 'admin_trust_center_extend', methods: ['POST'])]
    #[IsCsrfTokenValid('trust_center_extend')]
    public function extend(): Response
    {
        $extended = $this->sharing->extend($this->requireTenant());

        // An expired link is reissued, not revived: it may have been passed on long ago.
        $this->addFlash($extended ? 'success' : 'danger', $extended ? 'trust_center.admin.flash.extended' : 'trust_center.admin.flash.extend_expired');
        return $this->redirectToRoute('admin_trust_center_settings');
    }

    private function rememberLink(Request $request, string $token): void
    {
        $request->getSession()->set(self::NEW_LINK_SESSION_KEY, $this->urlGenerator->generate(
            'app_public_posture',
            ['token' => $token],
            UrlGeneratorInterface::ABSOLUTE_URL,
        ));
    }

    private function requireTenant(): Tenant
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw $this->createNotFoundException('No tenant context.');
        }
        return $tenant;
    }
}
