<?php

declare(strict_types=1);

namespace App\Tests\Controller\Audit;

use App\Entity\AuditChecklist;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\InternalAudit;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "A GET never writes": opening the checklist of an audit that has none yet, as somebody who does the audit work,
 * adds no items. The button (POST) does, and then the items are there.
 */
final class AuditChecklistReadingNeverWritesTest extends WebTestCase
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
    public function openingAnEmptyChecklistCreatesNoItemsButTheButtonDoes(): void
    {
        $unique = bin2hex(random_bytes(4));
        $tenant = (new Tenant())->setName('Checklist ' . $unique)->setCode('cl_' . $unique);
        $tenant->setActiveModules([...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'audits']);
        $this->keep($tenant);
        $user = (new User())->setEmail('cl_' . $unique . '@example.com')->setFirstName('A')->setLastName('B')
            ->setRoles(['ROLE_AUDITOR'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->keep($user);
        $framework = (new ComplianceFramework())->setName('CL ' . $unique)->setCode('CL' . strtoupper($unique))->setVersion('1')
            ->setApplicableIndustry('all')->setRegulatoryBody('t')->setActive(true)->setMandatory(false)->setCreatedAt(new \DateTimeImmutable());
        $this->keep($framework);
        $requirement = (new ComplianceRequirement())->setFramework($framework)->setRequirementId('CL-1')->setTitle('t')
            ->setDescription('t')->setCategory('t')->setPriority('medium');
        $this->keep($requirement);
        $audit = (new InternalAudit())->setTitle('Checklist ' . $unique)->setAuditNumber('CL-' . $unique)->setScope('s')
            ->setPlannedDate(new \DateTime('+1 month'))->setStatus('planned')->setTenant($tenant)->setScopedFramework($framework);
        $this->keep($audit);

        $this->client->loginUser($user);
        $this->client->request('GET', '/en/audit/' . $audit->getId() . '/checklist');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->items($audit), 'opening the page must not create the checklist');

        $form = $this->client->getCrawler()->filter('form[action$="/checklist/generate"]')->form();
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSame(1, $this->items($audit), 'the button builds it from the scope');
        foreach ($this->em->getRepository(AuditChecklist::class)->findBy(['audit' => $audit]) as $item) {
            $this->created[] = $item;
        }
    }

    private function items(InternalAudit $audit): int
    {
        $this->em->clear();

        return $this->em->getRepository(AuditChecklist::class)->count(['audit' => $audit->getId()]);
    }

    /** @param Tenant|User|ComplianceFramework|ComplianceRequirement|InternalAudit $entity */
    private function keep(object $entity): void
    {
        $this->em->persist($entity);
        $this->em->flush();
        $this->created[] = $entity;
    }
}
