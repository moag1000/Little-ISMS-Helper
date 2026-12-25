<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SupplierQuestionnaireRepository;
use App\Security\Token\PublicLinkAccess;
use App\Service\SupplierQuestionnaireService;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * PUBLIC (unauthenticated) supplier-questionnaire portal.
 *
 * The ONLY surface a supplier touches: a signed token link. No login, no
 * session, no tenant data beyond the questionnaire itself. Token is compared in
 * constant time (hash_equals) against the stored value; an unknown/closed token
 * 404s. Mirrors the Trust-Center disclosure-safety pattern.
 */
// @no-module-gate-required: anonymous token portal without tenant context — the `suppliers` gate
// is checked per link by PublicLinkAccess::admit() (the link's organisation, not the request's).
final class PublicSupplierQuestionnaireController extends AbstractController
{
    public function __construct(
        private readonly SupplierQuestionnaireRepository $repository,
        private readonly SupplierQuestionnaireService $service,
        private readonly TenantContext $tenantContext,
        private readonly PublicLinkAccess $linkAccess,
    ) {
    }

    #[Route('/supplier-questionnaire/{token}', name: 'public_supplier_questionnaire_show', methods: ['GET'], requirements: ['token' => '[a-f0-9]{64}'])]
    public function show(string $token): Response
    {
        $questionnaire = $this->resolve($token);

        return $this->render('supplier_questionnaire/public_show.html.twig', [
            'questionnaire' => $questionnaire,
            'token'         => $token,
            'closed'        => !$questionnaire->isOpenForResponse(),
        ]);
    }

    #[Route('/supplier-questionnaire/{token}', name: 'public_supplier_questionnaire_submit', methods: ['POST'], requirements: ['token' => '[a-f0-9]{64}'])]
    public function submit(string $token, Request $request): Response
    {
        $questionnaire = $this->resolve($token);

        if (!$this->isCsrfTokenValid('supplier_questionnaire_' . $token, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        // Anonymous request: the questionnaire's own tenant is the context
        // for this submission (lifecycle TenantGuard, tenant filter).
        // @tenant-pin-ok: web request only, kernel.reset clears it before the next request
        $this->tenantContext->setCurrentTenant($questionnaire->getTenant());

        /** @var array<string, string> $answers */
        $answers = $request->request->all('answers');
        $accepted = $this->service->submitResponse($questionnaire, $answers);

        return $this->render('supplier_questionnaire/public_done.html.twig', [
            'questionnaire' => $questionnaire,
            'accepted'      => $accepted,
        ]);
    }

    private function resolve(string $token): \App\Entity\SupplierQuestionnaire
    {
        $questionnaire = $this->repository->findOneByToken($token);

        // The table holds only the token's hash (S37b, T18); the lookup hashes the URL token,
        // the compare stays constant-time as defence in depth.
        if ($questionnaire === null || !$questionnaire->matchesPublicToken($token)) {
            throw $this->createNotFoundException('Questionnaire not found.');
        }

        // Organisation switched off or without the suppliers module: like an unknown link (Z-06).
        $tenant = $questionnaire->getTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('Questionnaire not found.');
        }
        $this->linkAccess->admit($tenant, 'suppliers', 'supplier_questionnaire');

        return $questionnaire;
    }
}
