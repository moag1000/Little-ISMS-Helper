<?php

declare(strict_types=1);

namespace App\Service\Tenant;

use App\Entity\Tenant;
use App\Repository\IncidentSlaConfigRepository;
use App\Repository\SupplierCriticalityLevelRepository;
use App\Repository\TenantRepository;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The one writer of an organisation's default rows (supplier criticality levels, incident SLAs).
 *
 * Until 2026-12 the two admin pages created them on a plain GET; a GET never writes. Now the rows
 * come at creation ({@see \App\EventListener\TenantDefaultsListener}) and, for organisations that
 * already exist, once from the automatic post-update run ({@see \App\Service\Update\PostUpdateRunner}).
 * Both are idempotent: a tenant that already has rows gets none added, one whose admin deleted every
 * level keeps the fallback values the readers apply.
 */
class TenantDefaults
{
    public function __construct(
        private readonly SupplierCriticalityLevelRepository $criticality,
        private readonly IncidentSlaConfigRepository $incidentSla,
        private readonly TenantRepository $tenants,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
    ) {
    }

    /**
     * Rows the tenant lacks (not persisted). The lookup runs scoped to that organisation: the tenant filter
     * would hide its rows from a request or job of another scope and every row would count as missing.
     *
     * @return list<object>
     */
    public function missingFor(Tenant $tenant): array
    {
        return $this->tenantContext->runAs(
            $tenant,
            fn (): array => [...$this->criticality->missingDefaultsFor($tenant), ...$this->incidentSla->missingDefaultsFor($tenant)],
        );
    }

    /**
     * Seeds every existing organisation.
     *
     * @return int rows created
     */
    public function seedAll(): int
    {
        $created = 0;
        foreach ($this->tenants->findAll() as $tenant) { // @bounded-load: one pass over the organisations in the post-update run, not a request path
            foreach ($this->missingFor($tenant) as $row) {
                $this->entityManager->persist($row);
                ++$created;
            }
        }
        if ($created > 0) {
            $this->entityManager->flush();
        }

        return $created;
    }
}
