<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\PublicUrlGenerator;
use App\Security\AzureOAuthAuthenticator;
use App\Security\LandingRoute;
use Symfony\Component\Security\Core\User\UserInterface;
use Exception;
use App\Security\SamlAuthFactory;
use App\Security\SamlMessageGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use App\Service\Sso\SsoProviderRegistry;
use App\Service\TenantContext;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

class SecurityController extends AbstractController
{
    public function __construct(
        private readonly SamlAuthFactory $samlAuthFactory,
        private readonly SamlMessageGuard $samlMessageGuard,
        private readonly TranslatorInterface $translator,
        private readonly SsoProviderRegistry $ssoRegistry,
        private readonly TenantContext $tenantContext,
        private readonly LandingRoute $landingRoute,
        private readonly PublicUrlGenerator $publicUrls,
        private readonly ?\Psr\Log\LoggerInterface $logger = null,
    ) {
    }

    // @csrf-exempt: form_login validates the authenticate CSRF token (security.yaml enable_csrf)
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        // Store locale preference from query parameter or browser preference
        $requested = $request->query->get('locale');
        $locale = (is_string($requested) && in_array($requested, ['de', 'en'], true) ? $requested : null)
            ?? $request->getSession()->get('_locale')
            ?? $request->getPreferredLanguage(['de', 'en'])
            ?? 'de';
        if (!in_array($locale, ['de', 'en'], true)) {
            $locale = 'de';
        }

        $request->getSession()->set('_locale', $locale);
        $request->setLocale($locale);

        // If user is already logged in, redirect to dashboard with locale
        if ($this->getUser() instanceof UserInterface) {
            return $this->redirectToRoute($this->landingRoute->routeFor($this->getUser()), ['_locale' => $locale]);
        }

        // Get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        // Last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        $response = $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'notices' => $this->loginNotices($request),
            'sso_providers' => $this->ssoRegistry->getLoginButtons(
                $this->tenantContext->getCurrentTenant(),
                $lastUsername !== '' ? $lastUsername : null
            ),
        ]);

        // Prevent caching of login page to ensure fresh CSRF tokens
        $response->setSharedMaxAge(0);
        $response->headers->addCacheControlDirective('no-cache', true);
        $response->headers->addCacheControlDirective('no-store', true);
        $response->headers->addCacheControlDirective('must-revalidate', true);

        return $response;
    }

    /**
     * What the last page wanted to say before it signed the person out. Turbo asks for this page by fetch and then
     * loads it again in full; the first answer must not use the message up (#1787). A full page load does.
     *
     * @return list<string>
     */
    private function loginNotices(Request $request): array
    {
        $session = $request->getSession();
        if (!$session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
            return [];
        }
        $bag = $session->getFlashBag();

        return array_values(array_filter(
            $request->headers->has('X-Turbo-Request-Id') ? $bag->peek('warning') : $bag->get('warning'),
            'is_string',
        ));
    }

    #[Route('/logout', name: 'app_logout', methods: ['GET'])]
    public function logout(): void
    {
        // This method can be blank - it will be intercepted by the logout key on your firewall
        // @intentional-assertion: Symfony firewall always intercepts /logout before this code runs
        throw new \LogicException('This method should never be reached.');
    }

    /**
     * Link to this controller to start the "connect" process for Azure OAuth
     */
    #[Route('/oauth/azure/connect', name: 'oauth_azure_connect', methods: ['GET'])]
    public function connectAzure(ClientRegistry $clientRegistry): Response
    {
        // Public since S25 (the rule once missed the locale prefix): an instance without
        // Azure configuration answers with the login page, not a 500.
        try {
            // S28 (F-14): redirect_uri from DEFAULT_URI, never from the Host header of this request.
            return $clientRegistry->getClient('azure')->redirect(
                ['openid', 'email', 'profile'],
                AzureOAuthAuthenticator::redirectOptions($this->publicUrls),
            );
        } catch (\Throwable $e) {
            $this->logger?->warning('Azure login redirect failed: {msg}', ['msg' => $e->getMessage()]);
            $this->addFlash('error', $this->translator->trans('security.error.azure_login_error', [], 'messages'));

            return $this->redirectToRoute('app_login');
        }
    }

    /**
     * After going to Azure, you're redirected back here
     * because this is the "redirect_route" you configured
     * in config/packages/knpu_oauth2_client.yaml
     */
    #[Route('/oauth/azure/check', name: 'oauth_azure_check', methods: ['GET'])]
    public function connectAzureCheck(): Response
    {
        // This route will never be reached - the AzureOAuthAuthenticator will intercept it
        return new Response('This should never be reached');
    }

    /**
     * SAML Login - Initiate SSO
     */
    #[Route('/saml/login', name: 'saml_login', methods: ['GET'])]
    public function samlLogin(Request $request): Response
    {
        try {
            $samlAuth = $this->samlAuthFactory->createAuth();
            // stay=true: OneLogin returns the URL instead of exit()ing, so the
            // request id can be remembered for the ACS (SamlMessageGuard).
            $url = $samlAuth->login(null, [], false, false, true);
            $nonce = $this->samlMessageGuard->rememberRequest((string) $samlAuth->getLastRequestID());
            $response = new RedirectResponse((string) $url);
            if ($nonce !== '') {
                $response->headers->setCookie(SamlMessageGuard::bindingCookie($nonce, $request->isSecure()));
            }

            return $response;
        } catch (\Throwable $e) {
            $this->addFlash('error', $this->translator->trans('security.error.saml_login_error', [], 'messages') . ': ' . $e->getMessage());
            return $this->redirectToRoute('app_login');
        }
    }

    /**
     * SAML Assertion Consumer Service - handles SAML response
     */
    // @csrf-exempt: IdP-initiated POST, authenticated by the signed SAML response
    #[Route('/saml/acs', name: 'saml_acs', methods: ['POST'])]
    public function samlAcs(): Response
    {
        // This route will be intercepted by AzureSamlAuthenticator
        return new Response('This should never be reached');
    }

    /**
     * SAML Metadata
     */
    #[Route('/saml/metadata', name: 'saml_metadata', methods: ['GET'])]
    public function samlMetadata(): Response
    {
        try {
            $samlAuth = $this->samlAuthFactory->createAuth();
            $settings = $samlAuth->getSettings();
            $metadata = $settings->getSPMetadata();
            $errors = $settings->validateMetadata($metadata);

            if (!empty($errors)) {
                // @intentional-assertion: SAML lib throws \Exception; caught immediately by the outer try-catch
                throw new Exception('Invalid SP metadata: ' . implode(', ', $errors));
            }

            $response = new Response($metadata);
            $response->headers->set('Content-Type', 'text/xml');

            return $response;
        } catch (\Throwable $e) {
            throw $this->createNotFoundException('Metadata generation failed: ' . $e->getMessage());
        }
    }

    /**
     * SAML Single Logout Service
     */
    // @csrf-exempt: IdP-initiated logout, authenticated by the signed SAML message
    #[Route('/saml/sls', name: 'saml_sls', methods: ['GET', 'POST'])]
    public function samlSls(): Response
    {
        try {
            $samlAuth = $this->samlAuthFactory->createAuth();
            $samlAuth->processSLO();

            $errors = $samlAuth->getErrors();
            if (!empty($errors)) {
                // @intentional-assertion: SAML lib throws \Exception; caught immediately by the outer try-catch
                throw new Exception('SAML SLO Error: ' . implode(', ', $errors));
            }

            return $this->redirectToRoute('app_login');
        } catch (\Throwable $e) {
            $this->addFlash('error', $this->translator->trans('security.error.saml_logout_error', [], 'messages') . ': ' . $e->getMessage());
            return $this->redirectToRoute('app_login');
        }
    }

    // Note: SAML Auth creation moved to SamlAuthFactory service (Symfony best practice)
    // This separates configuration logic from controller and enables proper parameter injection
}
