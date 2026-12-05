<?php

declare(strict_types=1);

namespace App\Service\Deadline\Configured;

use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\HorizonFilteredSource;
use App\Service\Deadline\HorizonValue;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * The one generic deadline source: reads a date field of a tenant-owned
 * entity as described by a {@see DeadlineTypeDefinition}. A new deadline type
 * of this shape is an entry in `config/deadline_types.yaml`, not a class.
 * Duties with logic of their own (computed dates, several records, rules
 * across records) stay a class implementing {@see DeadlineSource}.
 */
#[Exclude]
final class ConfiguredDeadlineSource implements DeadlineSource, HorizonFilteredSource, ProbesExistence
{
    public function __construct(
        public readonly DeadlineTypeDefinition $definition,
        private readonly EntityManagerInterface $entityManager,
        private readonly ExpressionLanguage $expressions,
        private readonly PropertyAccessorInterface $accessor,
    ) {
    }

    public function existenceProbe(): ExistenceProbe
    {
        $due = $this->definition->due;
        $metadata = $this->entityManager->getClassMetadata($this->definition->entity);

        return new ExistenceProbe($this->definition->entity, $due !== null && $metadata->hasField($due) ? $due : null);
    }

    public function slug(): string
    {
        return $this->definition->slug;
    }

    public function label(): string
    {
        return $this->definition->label;
    }

    public function requiredModule(): ?string
    {
        return $this->definition->module;
    }

    /**
     * Records of the tenant that carry the duty: those with the date set, or
     * all open ones when the type has no date.
     *
     * @return iterable<object>
     */
    public function findOpen(Tenant $tenant): iterable
    {
        $due = $this->definition->due;
        $records = $due !== null && $this->entityManager->getClassMetadata($this->definition->entity)->hasField($due)
            // a mapped date column: records without a date are no duty, so they are not loaded
            ? $this->withReadAssociations($this->entityManager->createQueryBuilder()
                ->select('e')
                ->from($this->definition->entity, 'e'))
                ->andWhere('e.tenant = :tenant')
                ->andWhere(sprintf('e.%s IS NOT NULL', $due))
                ->setParameter('tenant', $tenant)
                ->getQuery()
                ->getResult()
            : $this->entityManager->getRepository($this->definition->entity)->findBy(['tenant' => $tenant]);
        foreach ($records as $item) {
            if (($this->definition->due === null || $this->dueDateOf($item) !== null) && !$this->isCompleted($item)) {
                yield $item;
            }
        }
    }

    /**
     * Open records due on or before $horizon: the date filter runs in SQL when the
     * due path is a column of the entity, so a table of thousands of risks is not
     * hydrated for the few that are due (S31). A computed due path falls back to
     * {@see findOpen()}.
     *
     * @return iterable<object>
     */
    public function findOpenDueBy(Tenant $tenant, DateTimeImmutable $horizon): iterable
    {
        $due = $this->definition->due;
        $metadata = $this->entityManager->getClassMetadata($this->definition->entity);
        if ($due === null || !$metadata->hasField($due)) {
            yield from $this->findOpen($tenant);

            return;
        }
        $records = $this->withReadAssociations($this->entityManager->createQueryBuilder()
            ->select('e')
            ->from($this->definition->entity, 'e'))
            ->andWhere('e.tenant = :tenant')
            ->andWhere(sprintf('e.%s IS NOT NULL', $due))
            ->andWhere(sprintf('e.%s <= :horizon', $due))
            ->setParameter('tenant', $tenant)
            ->setParameter('horizon', HorizonValue::forColumn($horizon, $metadata->getTypeOfField($due)), $metadata->getTypeOfField($due))
            ->getQuery()
            ->getResult();
        $this->preloadPeopleCollections($records);
        foreach ($records as $item) {
            if (!$this->isCompleted($item)) {
                yield $item;
            }
        }
    }

    /**
     * The to-one records the title, the holders and the link read (`item.getRequirement()?.getFramework()`,
     * `responsiblePerson`) come with the record in one query: each one left as a lazy proxy costs a query per
     * record on My Day (8 reviews were 16 queries). Only associations the expressions name are joined.
     */
    private function withReadAssociations(\Doctrine\ORM\QueryBuilder $qb): \Doctrine\ORM\QueryBuilder
    {
        $metadata = $this->entityManager->getClassMetadata($this->definition->entity);
        $first = [...$this->definition->holders];
        $second = [];
        $text = $this->definition->title . ' ' . ($this->definition->routeIdPath ?? '');
        if (preg_match_all('/(?:item\.|^|\s)(?:get)?([A-Za-z]+)(?:\(\))?\??\.(?:get)?([A-Za-z]+)(?:\(\))?/', $text, $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $hit) {
                $first[] = lcfirst($hit[1]);
                $second[lcfirst($hit[1])][] = lcfirst($hit[2]);
            }
        }
        if (preg_match_all('/item\.(?:get)?([A-Za-z]+)\(/', $text, $m2) > 0) {
            array_push($first, ...array_map('lcfirst', $m2[1]));
        }
        $n = 0;
        foreach (array_unique($first) as $path) {
            if (!$metadata->hasAssociation($path) || !$metadata->isSingleValuedAssociation($path)) {
                continue;
            }
            $alias = 'j' . ++$n;
            $qb->leftJoin(sprintf('e.%s', $path), $alias)->addSelect($alias);
            $target = $this->entityManager->getClassMetadata($metadata->getAssociationTargetClass($path));
            if ($target->getName() === Person::class) {
                // a Person answers through the account linked to them (ResponsibilityResolver::accounts())
                $qb->leftJoin(sprintf('%s.linkedUser', $alias), 'u' . $n)->addSelect('u' . $n);
            }
            foreach (array_unique($second[$path] ?? []) as $next) {
                if ($target->hasAssociation($next) && $target->isSingleValuedAssociation($next)) {
                    $alias2 = 'j' . ++$n;
                    $qb->leftJoin(sprintf('%s.%s', $alias, $next), $alias2)->addSelect($alias2);
                }
            }
        }

        return $qb;
    }

    /**
     * Deputies and informed people are collections on the record; reading them per
     * record costs one query each. One fetch-join query per collection path fills them
     * for all records at once (the records are managed already, Doctrine initialises
     * their collections from it).
     *
     * @param list<object> $records
     */
    private function preloadPeopleCollections(array $records): void
    {
        if (count($records) < 2) {
            return;
        }
        $metadata = $this->entityManager->getClassMetadata($this->definition->entity);
        $ids = array_map($this->refId(...), $records);
        $paths = array_unique([...$this->definition->holders, ...$this->definition->deputies, ...$this->definition->inform]);
        foreach ($paths as $path) {
            if (!$metadata->hasAssociation($path) || !$metadata->isCollectionValuedAssociation($path)) {
                continue;
            }
            $this->entityManager->createQueryBuilder()
                ->select('e', 'p')
                ->from($this->definition->entity, 'e')
                ->leftJoin(sprintf('e.%s', $path), 'p')
                ->andWhere('e.id IN (:ids)')
                ->setParameter('ids', $ids)
                ->getQuery()
                ->getResult();
        }
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        if ($this->definition->due === null) {
            return null;
        }
        $value = $this->accessor->getValue($item, $this->definition->due);

        return $value instanceof DateTimeInterface ? $value : null;
    }

    public function titleOf(object $item): string
    {
        $title = trim((string) $this->expressions->evaluate($this->definition->title, ['item' => $item]));
        if ($title !== '') {
            return $title;
        }

        // A record whose title fields are all empty still needs a name: the list link of My Day is named by it (WCAG 2.4.4).
        $id = $this->accessor->isReadable($item, 'id') ? $this->accessor->getValue($item, 'id') : null;

        return $this->definition->label . ($id !== null ? ' #' . $id : '');
    }

    public function isCompleted(object $item): bool
    {
        return (bool) $this->expressions->evaluate($this->definition->done, ['item' => $item]);
    }

    public function refId(object $item): int
    {
        $ids = $this->entityManager->getClassMetadata($item::class)->getIdentifierValues($item);

        return (int) (reset($ids) ?: 0);
    }

    public function supports(object $item): bool
    {
        return is_a($item, $this->definition->entity);
    }

    public function responsibleOf(object $item): Responsibility
    {
        $responsibility = Responsibility::holders(...$this->people($item, $this->definition->holders));
        if ($this->definition->deputies !== []) {
            $responsibility = $responsibility->withDeputies(...$this->people($item, $this->definition->deputies));
        }
        if ($this->definition->roles !== []) {
            $responsibility = $responsibility->orRoles(...$this->definition->roles);
        }
        if ($this->definition->inform !== []) {
            $roles = array_values(array_filter($this->definition->inform, self::isRole(...)));
            $paths = array_values(array_filter($this->definition->inform, static fn (string $w): bool => !self::isRole($w)));
            $responsibility = $responsibility->alsoInform(...$roles, ...$this->people($item, $paths));
        }

        return $responsibility;
    }

    public function linkOf(object $item): ?RecordLink
    {
        if ($this->definition->route === null) {
            return null;
        }

        return new RecordLink(
            $this->definition->route,
            $this->definition->routeWithId ? ['id' => $this->linkIdOf($item)] : [],
        );
    }

    private function linkIdOf(object $item): int
    {
        if ($this->definition->routeIdPath === null) {
            return $this->refId($item);
        }
        $id = $this->accessor->getValue($item, $this->definition->routeIdPath);

        return is_numeric($id) ? (int) $id : 0;
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(
            bucket: $this->definition->bucket,
            leadDays: $this->definition->leadDays,
            normReference: $this->definition->norm,
        );
    }

    /**
     * @param list<string> $paths
     * @return list<User|Person>
     */
    private function people(object $item, array $paths): array
    {
        $people = [];
        foreach ($paths as $path) {
            $value = $path === 'self' ? $item : $this->accessor->getValue($item, $path);
            foreach (is_iterable($value) ? $value : [$value] as $candidate) {
                if ($candidate instanceof User || $candidate instanceof Person) {
                    $people[] = $candidate;
                }
            }
        }

        return $people;
    }

    private static function isRole(string $value): bool
    {
        return str_starts_with($value, 'ROLE_');
    }
}
