<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Lifecycle\LifecycleService;
use App\Service\AuditLogIntegrityService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S50: approving a policy that asks everybody for an acknowledgement creates one audited row per person.
 * The audit entries were written inside the running flush, each with a flush of its own: the cost grew with the
 * square of the audience (800 people took 50 s and ended in a server error). The entries are written after the
 * flush, together, and the chain stays whole.
 */
final class AuditWriteAfterFlushTest extends KernelTestCase
{
    private const PEOPLE = 60;

    #[Test]
    public function approvingAPolicyForManyPeopleWritesItsAuditRowsInOneFlushAndKeepsTheChain(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $tenant = (new Tenant())->setName('S50')->setCode('s50-' . bin2hex(random_bytes(3)));
        $em->persist($tenant);
        $actor = $this->user($tenant, 'actor');
        $em->persist($actor);
        for ($i = 0; $i < self::PEOPLE; $i++) {
            $em->persist($this->user($tenant, 'p' . $i));
        }
        $document = (new Document())
            ->setTenant($tenant)
            ->setFilename('s50.md')->setOriginalFilename('s50.md')->setMimeType('text/markdown')
            ->setFileSize(1)->setFilePath('s50')->setCategory('policy')
            ->setRequiresAcknowledgement(true);
        $em->persist($document);
        $em->flush();

        $container->get(TenantContext::class)->setCurrentTenant($tenant);
        $lifecycle = $container->get(LifecycleService::class);
        $lifecycle->transition($document, 'document_lifecycle', 'submit_for_review', $actor, null, null, true, null, true, true);

        $flushes = 0;
        $em->getEventManager()->addEventListener(Events::postFlush, new class ($flushes) {
            public function __construct(private int &$count)
            {
            }

            public function postFlush(PostFlushEventArgs $args): void
            {
                ++$this->count;
            }
        });
        $lifecycle->transition($document, 'document_lifecycle', 'approve', $actor, null, null, true, null, true, true);

        $connection = $em->getConnection();
        $pending = (int) $connection->fetchOne('SELECT COUNT(*) FROM policy_acknowledgement WHERE tenant_id = ?', [$tenant->getId()]);
        $logged = (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM audit_log WHERE tenant_id = ? AND entity_type = 'PolicyAcknowledgement' AND action = 'create'",
            [$tenant->getId()],
        );
        self::assertGreaterThanOrEqual(self::PEOPLE, $pending, 'the campaign created a row per person');
        self::assertSame($pending, $logged, 'every acknowledgement row is in the trail');
        self::assertLessThan(10, $flushes, 'the audit rows are written together, not with one flush each');
        self::assertSame(
            [],
            $container->get(AuditLogIntegrityService::class)->verifyChain($tenant)->issues,
            'the chain over the batch is whole',
        );

        $connection->executeStatement('DELETE FROM policy_acknowledgement WHERE tenant_id = ?', [$tenant->getId()]);
    }

    private function user(Tenant $tenant, string $name): User
    {
        return (new User())
            ->setEmail($name . '-' . bin2hex(random_bytes(3)) . '@s50.test')
            ->setFirstName('a')->setLastName('b')->setRoles(['ROLE_USER'])->setPassword('x')->setTenant($tenant);
    }
}
