<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use Doctrine\ORM\Mapping as ORM;

/**
 * Version column for parallel editing: edit forms carry the version they were opened with
 * (OptimisticLockFormExtension), a race on flush ends in a 409 (OptimisticLockSubscriber).
 * Every entity with an edit form uses this trait (tests/Contract/VersionedEntitiesExposeVersionTest).
 */
trait VersionedTrait
{
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
