<?php

declare(strict_types=1);

namespace App\Service\Deadline;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Initialises collections of already loaded records with one fetch-join query per collection and record
 * class. Reading a deputy list per record costs one query each — 17 audits were 17 queries on My Day.
 * The records are managed, so Doctrine fills their collections from the result (W12).
 */
final class PeopleCollectionPreloader
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param list<object> $records
     * @param list<string> $paths collection-valued association names
     */
    public function preload(array $records, array $paths): void
    {
        if (count($records) < 2 || $paths === []) {
            return;
        }
        $byClass = [];
        foreach ($records as $record) {
            $class = $this->entityManager->getClassMetadata($record::class)->getName();
            $ids = $this->entityManager->getClassMetadata($class)->getIdentifierValues($record);
            if ($ids !== []) {
                $byClass[$class][] = reset($ids);
            }
        }
        foreach ($byClass as $class => $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $metadata = $this->entityManager->getClassMetadata($class);
            foreach (array_unique($paths) as $path) {
                if (!$metadata->hasAssociation($path) || !$metadata->isCollectionValuedAssociation($path)) {
                    continue;
                }
                $this->entityManager->createQueryBuilder()
                    ->select('e', 'p')
                    ->from($class, 'e')
                    ->leftJoin(sprintf('e.%s', $path), 'p')
                    ->andWhere('e.id IN (:ids)')
                    ->setParameter('ids', $ids)
                    ->getQuery()
                    ->getResult();
            }
        }
    }
}
