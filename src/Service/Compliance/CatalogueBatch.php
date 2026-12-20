<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Writes a large catalogue in small flushes. Every new requirement gets its own audit entry, and that entry
 * flushes again while all requirements of the running flush are managed: one flush for 1,800 rows therefore
 * takes over a minute, many flushes of 50 a few seconds. Written rows are detached.
 *
 * Run it inside {@see EntityManagerInterface::wrapInTransaction()}: a half-loaded catalogue would count as loaded.
 */
final class CatalogueBatch
{
    private const int SIZE = 50;

    /** @var list<object> */
    private array $rows = [];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** The row must be complete: it may be written right away. */
    public function add(object $row): void
    {
        $this->entityManager->persist($row);
        $this->rows[] = $row;
        if (count($this->rows) >= self::SIZE) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        $this->entityManager->flush();
        foreach ($this->rows as $row) {
            $this->entityManager->detach($row);
        }
        $this->rows = [];
    }
}
