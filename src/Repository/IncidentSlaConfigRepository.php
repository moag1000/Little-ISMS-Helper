<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\IncidentSlaConfig;
use App\Entity\Tenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IncidentSlaConfig>
 */
class IncidentSlaConfigRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IncidentSlaConfig::class);
    }

    /**
     * @return IncidentSlaConfig[] Alle Severity-Configs eines Tenants.
     */
    public function findByTenant(Tenant $tenant): array
    {
        return $this->findBy(['tenant' => $tenant], ['severity' => 'ASC']);
    }

    public function findByTenantAndSeverity(Tenant $tenant, string $severity): ?IncidentSlaConfig
    {
        return $this->findOneBy(['tenant' => $tenant, 'severity' => $severity]);
    }

    /**
     * The default severity rows a tenant lacks. Pure read;
     * {@see \App\Service\Tenant\TenantDefaults} is the one writer. Without a row the
     * IncidentSlaConfigResolver reads the DEFAULTS.
     *
     * @return list<IncidentSlaConfig>
     */
    public function missingDefaultsFor(Tenant $tenant): array
    {
        if ($tenant->getId() === null) {
            return [];
        }
        $existing = array_map(fn (IncidentSlaConfig $c) => $c->getSeverity(), $this->findByTenant($tenant));
        $rows = [];
        foreach (IncidentSlaConfig::DEFAULTS as $severity => $hours) {
            if (in_array($severity, $existing, true)) {
                continue;
            }
            $rows[] = (new IncidentSlaConfig())->setTenant($tenant)->setSeverity($severity)->setResponseHours($hours);
        }

        return $rows;
    }
}
