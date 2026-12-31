<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Security\Mfa\MfaLoginListener;
use App\Security\SetupAccessChecker;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A password somebody else typed is temporary (#1759): until the person has set their own, every page of the web
 * firewall leads to the profile form. Runs after the second factor (priority 5), so the temporary password alone
 * never reaches the form. Only reads; the flag ends in {@see User::setPassword()}.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 3)]
final class PasswordChangeRequiredSubscriber
{
    private const ALLOWED_PREFIXES = [
        '/profile/edit',
        '/mfa-challenge',
        '/mfa-verify',
        '/logout',
        '/login',
        '/_wdt',
        '/_profiler',
        '/_error',
        '/assets',
        '/oauth/azure',
        '/saml',
    ];

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SetupAccessChecker $setupAccessChecker,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!$request->hasSession()) {
            return;
        }
        if ($this->security->getFirewallConfig($request)?->getName() !== MfaLoginListener::FIREWALL) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isPasswordChangeRequired()) {
            return;
        }
        $path = preg_replace('#^/[a-z]{2}(?=/|$)#', '', $request->getPathInfo()) ?? $request->getPathInfo();
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return;
            }
        }
        if (str_starts_with($path, '/setup') && !$this->setupAccessChecker->isSetupComplete()) {
            return;
        }

        $locale = $request->getLocale() ?: 'de';
        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_profile_edit', ['_locale' => $locale])));
    }
}
