<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Audit\AuditChainMonitor;
use App\Service\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `audit_chain_alert()` for the banner in base.html.twig (S46): a broken audit-log chain of the administrator's
 * organisation, or — for the instance operator — a missing signing key in production. Only administrators see it
 * (they can act), never on login, setup or error pages; one query per request.
 */
final class AuditChainAlertExtension extends AbstractExtension
{
    private const array BLOCKLIST_PREFIXES = ['app_login', 'app_logout', 'app_reset_password', 'app_register', 'setup_', '_'];

    /** @var array{reason: string, count: int, sample: string}|null|false */
    private array|null|false $cached = false;

    public function __construct(
        private readonly AuditChainMonitor $monitor,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('audit_chain_alert', $this->alert(...))];
    }

    /**
     * @return array{reason: string, count: int, sample: string}|null
     */
    public function alert(): ?array
    {
        if ($this->cached !== false) {
            return $this->cached;
        }

        return $this->cached = $this->compute();
    }

    /**
     * @return array{reason: string, count: int, sample: string}|null
     */
    private function compute(): ?array
    {
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            return null;
        }
        $route = (string) $this->requestStack->getCurrentRequest()?->attributes->get('_route', '');
        foreach (self::BLOCKLIST_PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return null;
            }
        }
        $tenantId = $this->tenantContext->getCurrentTenant()?->getId();

        return $this->monitor->alertFor(
            $tenantId ?? 0,
            $tenantId === null,
            $this->security->isGranted('ROLE_SUPER_ADMIN'),
        );
    }
}
