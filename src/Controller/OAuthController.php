<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\OAuthClient;
use App\Entity\User;
use App\EventSubscriber\ReadOnlyRoleSubscriber;
use App\EventSubscriber\SecurityHeadersSubscriber;
use App\Mcp\McpAuthChallenge;
use App\Mcp\McpSettings;
use App\Service\OAuth\OAuthException;
use App\Service\OAuth\OAuthServer;
use App\Service\OAuth\RedirectUriPolicy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * OAuth 2.1 authorization server for the assistant connection (MCP), so that claude.ai
 * (web, desktop, mobile) can be added as a custom connector: discovery documents (RFC 9728,
 * RFC 8414), dynamic client registration (RFC 7591), authorization endpoint with consent
 * page, token endpoint. Without locale prefix: claude.ai learns these URLs from the
 * discovery documents and the issuer is the bare address of the instance.
 *
 * The decisions live in {@see OAuthServer}; this class only translates HTTP. The access
 * token is an ordinary API token (bearer, hash only) valid on /mcp alone. Guide:
 * docs/user-guide/KI_ASSISTENT_MCP.md.
 */
final class OAuthController extends AbstractController
{
    private const array NO_STORE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'];

    public function __construct(
        private readonly OAuthServer $server,
        private readonly McpSettings $settings,
        private readonly McpAuthChallenge $challenge,
        private readonly ReadOnlyRoleSubscriber $readOnlyRoles,
    ) {
    }

    /** MCP: Authorization header of a 401 points here (RFC 9728). */
    // @csrf-exempt: read-only discovery document
    #[Route('/.well-known/oauth-protected-resource', name: 'app_oauth_resource_metadata', methods: ['GET'])]
    #[Route('/.well-known/oauth-protected-resource/mcp', name: 'app_oauth_resource_metadata_path', methods: ['GET'])]
    public function resourceMetadata(): JsonResponse
    {
        return new JsonResponse([
            'resource' => $this->mcpUrl(),
            'authorization_servers' => [$this->issuer()],
            'scopes_supported' => [OAuthServer::SCOPE_READ, OAuthServer::SCOPE_WRITE],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    // @csrf-exempt: read-only discovery document
    #[Route('/.well-known/oauth-authorization-server', name: 'app_oauth_server_metadata', methods: ['GET'])]
    public function serverMetadata(): JsonResponse
    {
        return new JsonResponse([
            'issuer' => $this->issuer(),
            'authorization_endpoint' => $this->url('app_oauth_authorize'),
            'token_endpoint' => $this->url('app_oauth_token'),
            'registration_endpoint' => $this->url('app_oauth_register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => [OAuthServer::SCOPE_READ, OAuthServer::SCOPE_WRITE],
            'client_id_metadata_document_supported' => false,
        ]);
    }

    /** Dynamic client registration: anonymous, throttled per IP, no rights until a person consents. */
    // @csrf-exempt: anonymous JSON endpoint, no cookie or session is read; a registration grants nothing
    #[Route('/oauth/register', name: 'app_oauth_register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        $data = json_decode((string) $request->getContent(), true);
        if (!is_array($data) || strlen((string) $request->getContent()) > 8192) {
            return $this->error(new OAuthException('invalid_client_metadata', 'Send a JSON object.'));
        }
        try {
            $client = $this->server->register($data);
        } catch (OAuthException $e) {
            return $this->error($e);
        }

        return new JsonResponse([
            'client_id' => $client->getClientId(),
            'client_id_issued_at' => $client->getCreatedAt()->getTimestamp(),
            'client_name' => $client->getName(),
            'redirect_uris' => $client->getRedirectUris(),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], Response::HTTP_CREATED, self::NO_STORE);
    }

    /** Consent page. Needs a full login (MFA included); the access rule sends anonymous visitors to the login form. */
    // @csrf-exempt: shows a form, changes nothing (the decision is a POST with CSRF token)
    #[Route('/oauth/authorize', name: 'app_oauth_authorize', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function authorize(Request $request): Response
    {
        $user = $this->currentUser();
        $this->denyWhileImpersonating();
        $request->setLocale(in_array($user->getLanguage(), ['de', 'en'], true) ? (string) $user->getLanguage() : 'de');
        try {
            $auth = $this->authorizationRequest($request->query);
        } catch (OAuthException $e) {
            return $this->render('oauth/error.html.twig', ['message' => $e->getMessage()], new Response('', Response::HTTP_BAD_REQUEST));
        }
        if ($auth['error'] !== null) {
            return $this->redirectWithError($auth['redirect_uri'], $auth['error'], $auth['state']);
        }
        $refusal = $this->server->refusalFor($user);
        if ($refusal !== null) {
            return $this->render('oauth/error.html.twig', ['message' => 'oauth.error.' . $refusal], new Response('', Response::HTTP_FORBIDDEN));
        }

        $tenant = $user->getTenant();

        return $this->render('oauth/authorize.html.twig', [
            'client' => $auth['client'],
            'redirect_host' => RedirectUriPolicy::hostOf($auth['redirect_uri']),
            'tenant' => $tenant,
            'user' => $user,
            'may_write' => $this->mayWrite($user),
            'params' => [
                'client_id' => $auth['client']->getClientId(),
                'redirect_uri' => $auth['redirect_uri'],
                'code_challenge' => $auth['code_challenge'],
                'state' => $auth['state'],
            ],
        ], $this->consentResponse($request, $auth['redirect_uri']));
    }

    #[Route('/oauth/authorize', name: 'app_oauth_decide', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[IsCsrfTokenValid('oauth_consent')]
    public function decide(Request $request): Response
    {
        $user = $this->currentUser();
        $this->denyWhileImpersonating();
        $request->setLocale(in_array($user->getLanguage(), ['de', 'en'], true) ? (string) $user->getLanguage() : 'de');
        try {
            $auth = $this->authorizationRequest($request->request);
        } catch (OAuthException $e) {
            return $this->render('oauth/error.html.twig', ['message' => $e->getMessage()], new Response('', Response::HTTP_BAD_REQUEST));
        }
        if ($auth['error'] !== null) {
            return $this->redirectWithError($auth['redirect_uri'], $auth['error'], $auth['state']);
        }
        if ($request->request->get('decision') !== 'approve') {
            return $this->redirectWithError($auth['redirect_uri'], 'access_denied', $auth['state']);
        }

        $canWrite = $request->request->getBoolean('can_write') && $this->mayWrite($user);
        try {
            $code = $this->server->issueCode($auth['client'], $user, $auth['redirect_uri'], $auth['code_challenge'], $canWrite);
        } catch (OAuthException) {
            return $this->redirectWithError($auth['redirect_uri'], 'access_denied', $auth['state']);
        }

        return $this->redirectTo($auth['redirect_uri'], ['code' => $code, 'state' => $auth['state']]);
    }

    /** Code or refresh token for tokens. Form-encoded (RFC 6749), public client, PKCE. */
    // @csrf-exempt: no cookie or session is read; the code, its PKCE verifier and the client id are the credentials
    #[Route('/oauth/token', name: 'app_oauth_token', methods: ['POST'])]
    public function token(Request $request): Response
    {
        $in = $request->request;
        try {
            $grant = (string) $in->get('grant_type');
            $clientId = (string) $in->get('client_id');
            $tokens = match ($grant) {
                'authorization_code' => $this->server->exchangeCode(
                    $clientId,
                    (string) $in->get('code'),
                    (string) $in->get('redirect_uri'),
                    (string) $in->get('code_verifier'),
                ),
                'refresh_token' => $this->server->refresh($clientId, (string) $in->get('refresh_token')),
                default => throw new OAuthException('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
            };
        } catch (OAuthException $e) {
            return $this->error($e);
        }

        return new JsonResponse([
            'access_token' => $tokens['access_token'],
            'token_type' => 'Bearer',
            'expires_in' => OAuthServer::ACCESS_LIFETIME_SECONDS,
            'refresh_token' => $tokens['refresh_token'],
            'scope' => $tokens['scope'],
        ], Response::HTTP_OK, self::NO_STORE);
    }

    /**
     * Stage 1 (client, redirect URI) errors throw: they are shown, never redirected, so
     * the endpoint is no open redirector. Stage 2 errors come back to be sent to the client.
     *
     * @return array{client: OAuthClient, redirect_uri: string, code_challenge: string, state: string, error: ?string}
     * @param InputBag<string> $in
     */
    private function authorizationRequest(InputBag $in): array
    {
        $client = $this->server->findClient((string) $in->get('client_id'))
            ?? throw new OAuthException('invalid_client', 'oauth.error.unknown_client');
        $redirectUri = (string) $in->get('redirect_uri');
        if (!$this->server->isRedirectRegistered($client, $redirectUri)) {
            throw new OAuthException('invalid_request', 'oauth.error.bad_redirect');
        }
        $state = mb_substr((string) $in->get('state'), 0, 512);
        $challenge = (string) $in->get('code_challenge');

        $error = null;
        if ($in->get('response_type', 'code') !== 'code') {
            $error = 'unsupported_response_type';
        } elseif (preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) !== 1 || $in->get('code_challenge_method') !== 'S256') {
            $error = 'invalid_request'; // PKCE with S256 is mandatory, no downgrade to plain
        } elseif ($in->has('resource') && (string) $in->get('resource') !== $this->mcpUrl()) {
            $error = 'invalid_target';
        }

        return ['client' => $client, 'redirect_uri' => $redirectUri, 'code_challenge' => $challenge, 'state' => $state, 'error' => $error];
    }

    /** A support admin acting as someone else must not mint a token that outlives the impersonation. */
    private function denyWhileImpersonating(): void
    {
        if ($this->isGranted('IS_IMPERSONATOR')) {
            throw $this->createAccessDeniedException('No OAuth consent while impersonating.');
        }
    }

    private function mayWrite(User $user): bool
    {
        $tenant = $user->getTenant();

        return $tenant !== null && $this->settings->isWriteEnabled($tenant) && !$this->readOnlyRoles->isReadOnlyUser();
    }

    /** The consent form may send the browser on to the client's redirect target: CSP form-action must allow exactly that origin. */
    private function consentResponse(Request $request, string $redirectUri): Response
    {
        $p = parse_url($redirectUri);
        $request->attributes->set(
            SecurityHeadersSubscriber::FORM_ACTION_ATTRIBUTE,
            ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : ''),
        );

        return new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    /** @param array<string, string> $params */
    private function redirectTo(string $redirectUri, array $params): RedirectResponse
    {
        $params = array_filter($params, static fn (string $v): bool => $v !== '');
        $url = $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return new RedirectResponse($url, Response::HTTP_FOUND, self::NO_STORE);
    }

    private function redirectWithError(string $redirectUri, string $error, string $state): RedirectResponse
    {
        return $this->redirectTo($redirectUri, ['error' => $error, 'state' => $state]);
    }

    private function error(OAuthException $e): JsonResponse
    {
        return new JsonResponse(['error' => $e->error, 'error_description' => $e->getMessage()], $e->status, self::NO_STORE);
    }

    private function url(string $route): string
    {
        return $this->challenge->url($route);
    }

    private function mcpUrl(): string
    {
        return $this->challenge->mcpUrl();
    }

    private function issuer(): string
    {
        return $this->challenge->issuer();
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
