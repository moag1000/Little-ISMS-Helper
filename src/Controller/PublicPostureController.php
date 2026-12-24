<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\TenantRepository;
use App\Security\Token\PublicLinkAccess;
use App\Service\PostureSnapshotService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Trust-Center — unauthenticated public compliance-posture endpoint.
 *
 * Route: GET /trust/{token}  (no /{_locale} prefix — registered via
 * public_posture_routes in config/routes.yaml, same pattern as infra probes).
 *
 * Security model:
 *  1. TenantRepository::findByPostureToken() queries the DB for a matching token.
 *  2. The DB stores only the SHA-256 of the token; hash_equals() compares in
 *     constant time. A link past `publicPostureTokenExpiresAt` answers 404.
 *  3. publicPostureEnabled must be true — disabled tenants return 404, giving
 *     no information about whether a tenant exists.
 *  4. PublicLinkAccess: the organisation must be active and have the compliance module; the access is logged.
 *  5. PostureSnapshotService returns ONLY §4-safe data (framework compliance %).
 *
 * TENANT-DISCLOSURE-SAFE: this is the ONLY unauthenticated tenant-data surface.
 */
class PublicPostureController extends AbstractController
{
    public function __construct(
        private readonly TenantRepository $tenantRepository,
        private readonly PostureSnapshotService $postureSnapshotService,
        private readonly PublicLinkAccess $linkAccess,
    ) {
    }

    #[Route('/trust/{token}', name: 'app_public_posture', methods: ['GET'])]
    public function show(string $token): Response
    {
        // The table holds only the token's hash (S37b, T18): the lookup hashes the URL token,
        // the compare stays constant-time. No match, or an expired link → the same 404.
        $tenant = $this->tenantRepository->findByPostureToken($token);
        if ($tenant === null || !$tenant->matchesPublicPostureToken($token) || $tenant->isPublicPostureTokenExpired()) {
            throw $this->createNotFoundException();
        }

        // Gate: sharing must be explicitly enabled
        if (!$tenant->isPublicPostureEnabled()) {
            throw $this->createNotFoundException();
        }

        // An organisation switched off or without the compliance module answers like an unknown link (Z-06).
        $this->linkAccess->admit($tenant, 'compliance', 'trust_center');

        $snapshot = $this->postureSnapshotService->getSnapshot($tenant);

        return $this->render('trust_center/public_posture.html.twig', [
            'snapshot' => $snapshot,
        ]);
    }
}
