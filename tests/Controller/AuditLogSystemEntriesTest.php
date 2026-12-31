<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1722: what the system writes (post-update run, command line) has no organisation. The instance operator
 * (super admin) reads it in the audit log; an organisation's administrator does not.
 */
final class AuditLogSystemEntriesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            $managed = $this->em->contains($entity) ? $entity : $this->em->find($entity::class, $entity->getId());
            if ($managed !== null) {
                $this->em->remove($managed);
                $this->em->flush();
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function theSuperAdminReadsSystemEntriesAnOrganisationAdminDoesNot(): void
    {
        $type = 'SysProbe' . bin2hex(random_bytes(4));
        static::getContainer()->get(AuditLogger::class)->logCreate($type, 4242, ['a' => 1], $type . ' created');
        $row = $this->em->getRepository(AuditLog::class)->findOneBy(['entityType' => $type]);
        self::assertInstanceOf(AuditLog::class, $row);
        self::assertNull($row->getTenant(), 'written by the system: no organisation');
        $this->created[] = $row;

        $modules = static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules();
        $tenant = (new Tenant())->setName('Sys ' . $type)->setCode('sys_' . bin2hex(random_bytes(3)));
        $tenant->setActiveModules($modules);
        $this->em->persist($tenant);
        $this->em->flush();
        $this->created[] = $tenant;
        $super = $this->user($tenant, ['ROLE_SUPER_ADMIN']);
        $admin = $this->user($tenant, ['ROLE_ADMIN']);

        // The list names no wording any more, so the row is recognised by the link to its detail page.
        $detail = static::getContainer()->get('router')->generate('app_audit_log_detail', ['id' => $row->getId(), '_locale' => 'en']);

        $this->client->loginUser($super);
        $this->client->request('GET', '/en/admin/audit-log/entity/' . $type . '/4242');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($detail, $this->client->getResponse()->getContent());

        $this->client->loginUser($admin);
        $this->client->request('GET', '/en/admin/audit-log/entity/' . $type . '/4242');
        self::assertStringNotContainsString($detail, (string) $this->client->getResponse()->getContent());
    }

    /** @param list<string> $roles */
    private function user(Tenant $tenant, array $roles): User
    {
        $user = (new User())->setEmail('sys_' . bin2hex(random_bytes(4)) . '@example.com')->setFirstName('S')->setLastName('Y')
            ->setRoles($roles)->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->created[] = $user;

        return $user;
    }
}
