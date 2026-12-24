<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ApiToken;
use App\Entity\User;
use App\EventSubscriber\ReadOnlyRoleSubscriber;
use App\Mcp\McpClientConfig;
use App\Mcp\McpSettings;
use App\Repository\ApiTokenRepository;
use App\Security\StepUp\CredentialStepUp;
use App\Security\StepUp\StepUpOutcome;
use App\Service\ApiTokenManager;
use App\Util\ListPage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Self-service read-only API token management for the logged-in user.
 */
#[IsGranted('ROLE_USER')]
final class ApiTokenController extends AbstractController
{
    public function __construct(
        private readonly ApiTokenRepository $repository,
        private readonly ApiTokenManager $manager,
        private readonly McpSettings $mcpSettings,
        private readonly ReadOnlyRoleSubscriber $readOnlyRoles,
        private readonly CredentialStepUp $stepUp,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/profile/api-tokens', name: 'app_api_tokens', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function index(Request $request): Response
    {
        return $this->renderPage($request, null);
    }

    // A remember-me session is challenged for the password first (S14, on the
    // page and on the POST): a token outlives the browser session, so it is
    // minted only after a real login.
    #[Route('/profile/api-tokens/create', name: 'app_api_tokens_create', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[IsCsrfTokenValid('api_token_create')]
    public function create(Request $request): Response
    {
        $user = $this->currentUser();
        // S45 (Z-02): a token outlives a password change, so it is minted only with proof of the current
        // credential — a stolen session must not leave a token behind
        $outcome = $this->stepUp->verifyRequest($user, $request);
        if ($outcome !== StepUpOutcome::Ok) {
            $this->addFlash('danger', $this->translator->trans($outcome->flashKey(), [], 'mfa'));

            return $this->redirectToRoute('app_api_tokens', ['_locale' => $request->getLocale()]);
        }
        $label = trim((string) $request->request->get('label')) ?: 'API token';
        $expiresRaw = $request->request->get('expires_days');
        $expiresDays = is_numeric($expiresRaw) ? (int) $expiresRaw : null;

        // Reviewer roles stay read-only: they never get a writing token.
        $canWrite = $request->request->getBoolean('can_write') && !$this->readOnlyRoles->isReadOnlyUser();

        $plain = $this->manager->mint($user, $label, $expiresDays, $canWrite);

        // Render the list with the freshly-minted plaintext shown ONCE.
        return $this->renderPage($request, $plain);
    }

    #[Route('/profile/api-tokens/{id}/revoke', name: 'app_api_tokens_revoke', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('api_token_revoke')]
    public function revoke(int $id, Request $request): Response
    {
        $user = $this->currentUser();
        $token = $this->repository->find($id);
        if (!$token instanceof ApiToken || $token->getUser()?->getId() !== $user->getId()) {
            throw $this->createNotFoundException('Token not found.');
        }

        $this->manager->revoke($token);
        $this->addFlash('success', 'api_token.flash.revoked');

        return $this->redirectToRoute('app_api_tokens', ['_locale' => $request->getLocale()]);
    }

    private function renderPage(Request $request, ?string $newToken): Response
    {
        $user = $this->currentUser();
        $tenant = $user->getTenant();
        $mcpUrl = $this->generateUrl('app_mcp_endpoint', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->render('api_token/index.html.twig', [
            'page'        => ListPage::fromRequest($this->repository->findBy(['user' => $user, 'refreshConsumed' => false], ['createdAt' => 'DESC']), $request), // @bounded-load: the person's own tokens
            'new_token'   => $newToken,
            'step_up'     => ['password' => $this->stepUp->acceptsPassword($user), 'code' => $this->stepUp->acceptsCode($user)],
            'mcp_enabled' => $tenant !== null && $this->mcpSettings->isEnabled($tenant),
            'mcp_write_enabled' => $tenant !== null && $this->mcpSettings->isWriteEnabled($tenant)
                && !$this->readOnlyRoles->isReadOnlyUser(),
            'mcp_oauth_enabled' => $tenant !== null && $this->mcpSettings->isOauthEnabled($tenant),
            'mcp_url'     => $mcpUrl,
            'mcp_snippets' => McpClientConfig::snippets($mcpUrl, $newToken),
        ]);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
