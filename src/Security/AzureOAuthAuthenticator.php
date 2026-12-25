<?php

declare(strict_types=1);

namespace App\Security;

use App\Http\PublicUrlGenerator;
use DateTimeImmutable;
use TheNetworg\OAuth2\Client\Provider\AzureResourceOwner;
use App\Entity\User;
use App\Service\Sso\AzureAccountAudit;
use App\Service\Sso\SsoAccountLinkPolicy;
use App\Service\Sso\SsoClaimPolicy;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use App\Repository\TenantRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

class AzureOAuthAuthenticator extends OAuth2Authenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly ClientRegistry $clientRegistry,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly RouterInterface $router,
        private readonly TenantRepository $tenantRepository,
        #[Autowire('%env(bool:default:app.azure_allow_email_linking_default:AZURE_ALLOW_EMAIL_LINKING)%')]
        private readonly bool $allowEmailLinking = false,
        private readonly ?LoggerInterface $logger = null,
        #[Autowire('%env(default::AZURE_TENANT_ID)%')]
        private readonly ?string $azureTenantId = null,
        #[Autowire('%env(default::AZURE_ALLOWED_TENANT_IDS)%')]
        private readonly ?string $azureAllowedTenantIds = null,
        private readonly ?PublicUrlGenerator $publicUrls = null,
        private readonly ?AzureAccountAudit $accountAudit = null,
    ) {
    }

    /**
     * The Azure redirect_uri, built like every link that leaves the session
     * ({@see PublicUrlGenerator}: DEFAULT_URI, not the Host header). Used for the
     * authorisation request and the token request, which must name the same URI.
     *
     * @return array{redirect_uri?: string}
     */
    public static function redirectOptions(?PublicUrlGenerator $publicUrls): array
    {
        return $publicUrls === null ? [] : ['redirect_uri' => $publicUrls->generate('oauth_azure_check')];
    }

    public function supports(Request $request): ?bool
    {
        // Continue ONLY if the current route matches the check route
        return $request->attributes->get('_route') === 'oauth_azure_check';
    }

    public function authenticate(Request $request): Passport
    {
        $oAuth2Client = $this->clientRegistry->getClient('azure');
        // S28 (F-14): the same redirect_uri as the authorisation request — from DEFAULT_URI, never the Host header.
        $accessToken = $this->fetchAccessToken($oAuth2Client, self::redirectOptions($this->publicUrls));

        return new SelfValidatingPassport(
            new UserBadge($accessToken->getToken(), function () use ($accessToken, $oAuth2Client) {
                /** @var AzureResourceOwner $resourceOwner */
                $resourceOwner = $oAuth2Client->fetchUserFromToken($accessToken);

                // S9: only a directory the operator configured — with a
                // multi-tenant app registration any Entra directory could
                // otherwise sign in with a freely set e-mail (SsoClaimPolicy).
                SsoClaimPolicy::assertAzureTenant(
                    $resourceOwner->claim('tid'),
                    SsoClaimPolicy::allowedAzureTenants($this->azureTenantId, $this->azureAllowedTenantIds),
                );

                // Extract user data from Azure
                $email = $resourceOwner->claim('email') ?? $resourceOwner->claim('upn');
                $azureObjectId = $resourceOwner->getId();
                $firstName = $resourceOwner->claim('given_name') ?? '';
                $lastName = $resourceOwner->claim('family_name') ?? '';
                $jobTitle = $resourceOwner->claim('jobTitle');
                $department = $resourceOwner->claim('department');

                // Find or create user
                $user = $this->userRepository->findByAzureObjectId($azureObjectId);
                $linkedByEmail = false;
                $previousProvider = null;

                if (!$user instanceof User) {
                    $user = $this->userRepository->findOneBy(['email' => $email]);
                    if ($user instanceof User) {
                        SsoAccountLinkPolicy::assertMayLinkAzureByEmail(
                            $user,
                            $this->allowEmailLinking,
                            $this->logger,
                            SsoClaimPolicy::isEmailVerified(['xms_edov' => $resourceOwner->claim('xms_edov'), 'email_verified' => $resourceOwner->claim('email_verified')]),
                        );
                        $linkedByEmail = true;
                        $previousProvider = $user->getAuthProvider();
                    }
                }

                $created = !$user;
                if (!$user) {
                    // Create new user
                    $user = new User();
                    $user->setEmail($email);
                    $user->setIsVerified(true);
                    // Azure carries no organisation: on a single-organisation installation the
                    // account belongs to the sole one (otherwise it sees no organisation's data).
                    $user->setTenant($this->tenantRepository->findSoleTenant());
                }

                // Update user data from Azure
                $user->setAzureObjectId($azureObjectId);
                $user->setAzureTenantId($resourceOwner->claim('tid'));
                $user->setAuthProvider('azure_oauth');
                $user->setFirstName($firstName);
                $user->setLastName($lastName);

                if ($jobTitle) {
                    $user->setJobTitle($jobTitle);
                }
                if ($department) {
                    $user->setDepartment($department);
                }

                // Store additional Azure metadata
                $user->setAzureMetadata([
                    'upn' => $resourceOwner->claim('upn'),
                    'oid' => $azureObjectId,
                    'tid' => $resourceOwner->claim('tid'),
                    'preferred_username' => $resourceOwner->claim('preferred_username'),
                ]);

                $user->setLastLoginAt(new DateTimeImmutable());
                $user->setUpdatedAt(new DateTimeImmutable());

                $this->entityManager->persist($user);
                $this->entityManager->flush();
                if ($created) {
                    $this->accountAudit?->provisioned($user, 'azure_oauth');
                } elseif ($linkedByEmail) {
                    $this->accountAudit?->linked($user, 'azure_oauth', $previousProvider);
                }

                return $user;
            })
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // Redirect to dashboard after successful login
        $targetUrl = $this->router->generate('app_home');

        return new RedirectResponse($targetUrl);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $message = strtr($exception->getMessageKey(), $exception->getMessageData());
        if ($exception instanceof CustomUserMessageAuthenticationException && $request->hasSession()) {
            $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);
        }

        return new RedirectResponse(
            $this->router->generate('app_login', ['error' => $message])
        );
    }

    /**
     * Called when authentication is needed, but it's not sent.
     * This redirects to the 'login'.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse(
            $this->router->generate('app_login'),
            Response::HTTP_TEMPORARY_REDIRECT
        );
    }
}
