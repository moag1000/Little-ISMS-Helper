<?php

declare(strict_types=1);

namespace App\Security\Token;

use App\Entity\Tenant;
use App\Service\ModuleConfigurationService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The one check in front of every link nobody logs in for (Trust Center, supplier questionnaire):
 * the link's organisation must be active and its module switched on, otherwise the link answers
 * like an unknown one (404, no hint that the organisation exists). A call that passes is logged.
 *
 * A GET never writes (Michel's line), so the access record is a log line without personal data
 * (no IP, no token), not a database row.
 */
final class PublicLinkAccess
{
    public function __construct(
        private readonly ModuleConfigurationService $modules,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param string $kind short name of the link type, e.g. `trust_center` */
    public function admit(Tenant $tenant, string $module, string $kind): void
    {
        if ($tenant->getStatus() !== Tenant::STATUS_ACTIVE || !$tenant->isActive()
            || !$this->modules->isModuleActiveForTenant($module, $tenant)
        ) {
            $this->logger->notice('public_link.refused', ['kind' => $kind, 'tenantId' => $tenant->getId()]);

            throw new NotFoundHttpException();
        }

        $this->logger->info('public_link.access', ['kind' => $kind, 'tenantId' => $tenant->getId()]);
    }
}
