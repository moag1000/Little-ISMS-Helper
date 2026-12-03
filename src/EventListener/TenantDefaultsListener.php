<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Tenant;
use App\Service\Tenant\TenantDefaults;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;

/**
 * A new organisation gets its default rows (supplier criticality, incident SLA) with its creation — no
 * page creates them on a GET any more. The rows are written after the flush that created the
 * organisation (no flush inside postPersist, pitfall 1b); what is still missing is looked up then, so a
 * creator that brought its own rows (restore, test data factory) is not doubled (unique tenant + code).
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postFlush)]
final class TenantDefaultsListener
{
    /** @var list<Tenant> */
    private array $created = [];

    public function __construct(
        private readonly TenantDefaults $defaults,
    ) {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $tenant = $args->getObject();
        if ($tenant instanceof Tenant) {
            $this->created[] = $tenant;
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->created === []) {
            return;
        }
        $tenants = $this->created;
        $this->created = []; // first: the flush below comes back through here
        $em = $args->getObjectManager();
        if (!$em->isOpen()) {
            return;
        }

        $persisted = false;
        foreach ($tenants as $tenant) {
            foreach ($this->defaults->missingFor($tenant) as $row) {
                $em->persist($row);
                $persisted = true;
            }
        }
        if ($persisted) {
            $em->flush();
        }
    }
}
