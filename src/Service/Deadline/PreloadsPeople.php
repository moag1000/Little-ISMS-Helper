<?php

declare(strict_types=1);

namespace App\Service\Deadline;

/**
 * A {@see DeadlineSource} whose {@see DeadlineSource::responsibleOf()} reads people collections of the
 * record (deputies, team members). {@see ObligationInbox} fills them for all records of the source with
 * one query per collection ({@see PeopleCollectionPreloader}) instead of one query per record (W12).
 */
interface PreloadsPeople
{
    /**
     * Associations (collection-valued or to-one holders) on the record class that responsibleOf() reads.
     *
     * @return list<string>
     */
    public function peopleCollections(): array;
}
