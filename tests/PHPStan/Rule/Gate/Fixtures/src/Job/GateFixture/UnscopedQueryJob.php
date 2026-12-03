<?php

declare(strict_types=1);

namespace App\Job\GateFixture;

use App\Entity\Asset;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\EntityManagerInterface;

/** Unscoped tenant query fixture (background code): every `expect:` line is a mutation the rule must report. */
final class UnscopedQueryJob
{
    public function __construct(
        private readonly AssetRepository $assets,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function findAll(): array
    {
        return $this->assets->findAll(); // expect: tenant.unscopedBackgroundQuery
    }

    public function literalWithoutTenant(): array
    {
        return $this->assets->findBy(['status' => 'x']); // expect: tenant.unscopedBackgroundQuery
    }

    public function oneByName(): ?Asset
    {
        return $this->assets->findOneBy(['name' => 'x']); // expect: tenant.unscopedBackgroundQuery
    }

    public function oneByNameViaEntityManager(): ?Asset
    {
        return $this->em->getRepository(Asset::class)->findOneBy(['name' => 'x']); // expect: tenant.unscopedBackgroundQuery
    }

    public function scopedByTenant(Tenant $tenant): array
    {
        return $this->assets->findBy(['tenant' => $tenant, 'status' => 'x']);
    }

    public function scopedById(array $ids): array
    {
        return $this->assets->findBy(['id' => $ids]);
    }

    public function scopedByRelation(\App\Entity\User $user): array
    {
        return $this->assets->findBy(['ownerUser' => $user]);
    }

    public function criteriaVariable(array $criteria): array
    {
        return $this->assets->findBy($criteria); // expect: tenant.unscopedBackgroundQuery
    }

    public function criteriaVariableWithKnownShape(Tenant $tenant): array
    {
        $criteria = ['tenant' => $tenant];

        return $this->assets->findBy($criteria);
    }

    public function tenantNull(): array
    {
        return $this->assets->findBy(['tenant' => null]); // expect: tenant.unscopedBackgroundQuery
    }

    public function spread(array $extra): array
    {
        return $this->assets->findBy(['status' => 'x', ...$extra]); // expect: tenant.unscopedBackgroundQuery
    }

    public function queryBuilderOfTheEntityManager(): array
    {
        return $this->em->createQueryBuilder()->select('a')->from(Asset::class, 'a')->getQuery()->getResult(); // expect: tenant.unscopedBackgroundQuery
    }

    public function queryBuilderOfTheRepository(): array
    {
        return $this->assets->createQueryBuilder('a')->getQuery()->getResult(); // expect: tenant.unscopedBackgroundQuery
    }

    public function dql(): array
    {
        return $this->em->createQuery('SELECT a FROM App\Entity\Asset a')->getResult(); // expect: tenant.unscopedBackgroundQuery
    }

    public function queryBuilderWithTenant(Tenant $tenant): array
    {
        return $this->em->createQueryBuilder()->select('a')->from(Asset::class, 'a')
            ->where('a.tenant = :tenant')->setParameter('tenant', $tenant)->getQuery()->getResult();
    }

    public function dqlWithTenant(Tenant $tenant): array
    {
        return $this->em->createQuery('SELECT a FROM App\Entity\Asset a WHERE a.tenant = :t')
            ->setParameter('t', $tenant)->getResult();
    }

    public function callUserFuncArrayCallable(): mixed
    {
        return call_user_func([$this->assets, 'findAll']); // expect: tenant.unscopedBackgroundQuery
    }

    public function firstClassCallable(): \Closure
    {
        return $this->assets->findAll(...); // expect: tenant.unscopedBackgroundQuery
    }

    public function matchingWithoutScope(): array
    {
        return $this->assets->matching(new Criteria())->toArray(); // expect: tenant.unscopedBackgroundQuery
    }

    public function matchingScoped(Tenant $tenant): array
    {
        return $this->assets->matching(Criteria::create()->where(Criteria::expr()->eq('tenant', $tenant)))->toArray();
    }

    /** @param Collection<int, Asset> $loaded */
    public function matchingOnALoadedCollection(Collection $loaded): array
    {
        return $loaded->matching(new Criteria())->toArray();
    }

    public function otherEntitiesAreNotTenantOwned(): array
    {
        return $this->em->getRepository(Tenant::class)->findAll();
    }
}
