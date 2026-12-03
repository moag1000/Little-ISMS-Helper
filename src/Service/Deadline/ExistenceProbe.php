<?php

declare(strict_types=1);

namespace App\Service\Deadline;

/**
 * What {@see DeadlineProbe} asks the database about a source: does the tenant have a record of this class
 * (with the date column set and due by the horizon, when the source filters by date)? A probe is a
 * pre-filter only — it may say "yes" for records the source then drops, never "no" for one it would keep.
 */
final readonly class ExistenceProbe
{
    /**
     * @param class-string $entityClass tenant-owned entity the source reads
     * @param string|null $dueField column field the source filters by horizon (null = any record counts)
     */
    public function __construct(
        public string $entityClass,
        public ?string $dueField = null,
    ) {
    }
}
