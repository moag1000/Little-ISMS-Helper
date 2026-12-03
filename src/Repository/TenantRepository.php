<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Tenant Repository
 *
 * Repository for querying Tenant entities with custom business logic queries.
 *
 * @extends ServiceEntityRepository<Tenant>
 *
 * @method Tenant|null find($id, $lockMode = null, $lockVersion = null)
 * @method Tenant|null findOneBy(array $criteria, array $orderBy = null)
 * @method Tenant[]    findAll()
 * @method Tenant[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TenantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tenant::class);
    }

    /**
     * The only organisation of a single-organisation installation, null as soon
     * as there are none or several. Accounts created without an organisation
     * (setup wizard admin, global SSO provider, CLI) belong to it: the tenant
     * filter shows an account without an organisation no organisation's data.
     */
    public function findSoleTenant(): ?Tenant
    {
        $tenants = $this->createQueryBuilder('t')->setMaxResults(2)->getQuery()->getResult();

        return count($tenants) === 1 ? $tenants[0] : null;
    }

    /**
     * Find all active tenants.
     *
     * @return Tenant[] Array of active Tenant entities sorted by name
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('t.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find tenant by Azure AD tenant ID for SSO integration.
     *
     * @param string $azureTenantId Azure AD tenant identifier
     * @return Tenant|null Tenant entity or null if not found
     */
    public function findByAzureTenantId(string $azureTenantId): ?Tenant
    {
        return $this->createQueryBuilder('t')
            ->where('t.azureTenantId = :azureTenantId')
            ->setParameter('azureTenantId', $azureTenantId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find tenant by unique code.
     *
     * @param string $code Tenant code identifier
     * @return Tenant|null Tenant entity or null if not found
     */
    public function findByCode(string $code): ?Tenant
    {
        return $this->createQueryBuilder('t')
            ->where('t.code = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trust-Center — locate a tenant by its public posture token.
     *
     * The controller performs constant-time `hash_equals()` validation and
     * checks `publicPostureEnabled` before rendering any data.
     * This method simply queries by token; it does NOT enforce the enabled
     * gate — that is the controller's responsibility.
     *
     * @param string $token The raw URL token from /trust/{token} (the lookup hashes it)
     * @return Tenant|null Tenant entity or null when no token matches
     */
    public function findByPostureToken(string $token): ?Tenant
    {
        return $this->createQueryBuilder('t')
            ->where('t.publicPostureToken = :token')
            ->setParameter('token', \App\Security\Token\PublicLinkToken::hash($token))
            ->getQuery()
            ->getOneOrNullResult();
    }
}
