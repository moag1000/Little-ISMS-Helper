<?php

declare(strict_types=1);

namespace App\Service\Deadline;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Initialises associations of already loaded records with one fetch-join query per association and record
 * class. Reading a deputy list per record costs one query each — 17 audits were 17 queries on My Day; the same
 * holds for a to-one holder (assessor, owner) that is still a lazy proxy: one query per record.
 * The records are managed, so Doctrine fills their associations from the result (W12).
 */
final class PeopleCollectionPreloader
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param array<object> $records
     * @param list<string> $paths association names (collection-valued or to-one)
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
            // All to-one holders in ONE query (no row multiplication); each collection needs its own.
            $single = array_values(array_filter(
                array_unique($paths),
                static fn (string $path): bool => $metadata->hasAssociation($path) && $metadata->isSingleValuedAssociation($path),
            ));
            if ($single !== []) {
                $qb = $this->entityManager->createQueryBuilder()->select('e')->from($class, 'e');
                foreach ($single as $i => $path) {
                    $qb->leftJoin(sprintf('e.%s', $path), 'p' . $i)->addSelect('p' . $i);
                }
                $qb->andWhere('e.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult();
            }
            foreach (array_unique($paths) as $path) {
                if ($metadata->hasAssociation($path) && $metadata->isCollectionValuedAssociation($path)) {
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
}
