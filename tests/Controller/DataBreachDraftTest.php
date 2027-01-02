<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DataBreach;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\Registry;

/**
 * The automatic draft of a data breach (from an incident) lacks the content of the notification on purpose: the DPO
 * completes it. Draft is a state of the rules, not a violation (DataBreach::getGroupSequence()): the draft can be saved
 * in parts through the real form; outside the draft the same form refuses, the content is required, and no step out of the
 * draft or later passes the workflow without it (DataBreachReportableGuard). The database is read after each submit.
 */
#[AllowMockObjectsWithoutExpectations]
final class DataBreachDraftTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $dpo;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $modules = $this->createMock(ModuleConfigurationService::class);
        $modules->method('isModuleActive')->willReturn(true);
        $modules->method('isModuleActiveForTenant')->willReturn(true);
        static::getContainer()->set(ModuleConfigurationService::class, $modules);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $id = bin2hex(random_bytes(5));
        $this->tenant = (new Tenant())->setName('Draft ' . $id)->setCode('dft_' . $id);
        $this->dpo = (new User())->setEmail('dpo-' . $id . '@example.test')->setFirstName('Dora')->setLastName('Pohl')
            ->setRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_DPO', 'ROLE_CISO', 'ROLE_MANAGER'])
            ->setPassword('hashed')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($this->tenant);
        $this->em->persist($this->dpo);
        $this->em->flush();
        $this->created = [$this->tenant, $this->dpo];
        $this->client->loginUser($this->dpo);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        foreach (array_reverse($this->created) as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                    $this->em->flush();
                }
            } catch (\Throwable) {
                $this->em->clear();
            }
        }
        parent::tearDown();
    }

    /** What createFromIncident() leaves: the incident's facts, no content of the notification. */
    private function automaticDraft(string $status = 'draft'): DataBreach
    {
        $id = bin2hex(random_bytes(4));
        $breach = (new DataBreach())->setTenant($this->tenant)->setReferenceNumber('BR-' . $id)->setTitle('Draft from incident ' . $id)
            ->setSeverity('high')->setDetectedAt(new \DateTimeImmutable())->setRequiresSubjectNotification(false)
            ->setDataProtectionOfficer($this->dpo)->setAssessor($this->dpo);
        $breach->setStatus($status); // @phpstan-ignore lifecycle.directSetStatus (test fixture)
        $this->em->persist($breach);
        $this->em->flush();
        $this->created[] = $breach;

        return $breach;
    }

    private function editForm(DataBreach $breach): Form
    {
        $crawler = $this->client->request('GET', '/en/data-breach/' . $breach->getId() . '/edit');
        self::assertResponseIsSuccessful();
        $node = $crawler->filter('input[name^="data_breach["]')->first()->ancestors()->filter('form')->first()->getNode(0);
        self::assertInstanceOf(\DOMElement::class, $node);

        return new Form($node, $crawler->getUri());
    }

    #[Test]
    public function theDraftSavesInPartsThroughTheRealForm(): void
    {
        $breach = $this->automaticDraft();
        $id = $breach->getId();
        $form = $this->editForm($breach);
        $form['data_breach[title]'] = 'Draft completed in parts';
        $this->client->submit($form);

        $errors = [];
        foreach ($this->client->getCrawler()->filter('[id$="_errors"], .alert-danger') as $n) {
            $errors[] = trim(preg_replace('/\s+/', ' ', $n->textContent) ?? '');
        }
        self::assertTrue($this->client->getResponse()->isRedirect(), 'a draft without the content of the notification saves: ' . implode(' | ', $errors));
        $this->em->clear();
        $stored = $this->em->find(DataBreach::class, $id);
        self::assertSame('Draft completed in parts', $stored->getTitle());
        self::assertSame('draft', $stored->getStatus());
        self::assertSame([], $stored->getDataCategories());
    }

    #[Test]
    public function outsideTheDraftTheSameFormRefusesAndStoresNothing(): void
    {
        $breach = $this->automaticDraft('under_assessment');
        $id = $breach->getId();
        $form = $this->editForm($breach);
        $form['data_breach[title]'] = 'Must not be stored';
        $this->client->submit($form);

        self::assertFalse($this->client->getResponse()->isRedirect(), 'the content of the notification is required outside the draft');
        $this->em->clear();
        self::assertNotSame('Must not be stored', $this->em->find(DataBreach::class, $id)->getTitle());
    }

    #[Test]
    public function everyPathThatValidatesAppliesTheStateOfTheRules(): void
    {
        $validator = static::getContainer()->get(ValidatorInterface::class);
        $breach = $this->automaticDraft();
        self::assertCount(0, $validator->validate($breach), 'the draft is valid');

        $breach->setStatus('under_assessment'); // @phpstan-ignore lifecycle.directSetStatus (test fixture)
        $paths = [];
        foreach ($validator->validate($breach) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }
        sort($paths);
        self::assertSame(['breachNature', 'dataCategories', 'dataSubjectCategories', 'likelyConsequences', 'measuresTaken'], $paths);
    }

    #[Test]
    public function noStepOutOfTheDraftPassesWithoutTheContent(): void
    {
        $breach = $this->automaticDraft();
        $workflow = static::getContainer()->get('workflow.registry');
        self::assertInstanceOf(Registry::class, $workflow);
        $machine = $workflow->get($breach, 'data_breach_lifecycle');
        self::assertFalse($machine->can($breach, 'assess'), 'assess waits for the content');

        $breach->setDataCategories(['identification'])->setDataSubjectCategories(['customers'])->setBreachNature('What happened')
            ->setLikelyConsequences('Consequences')->setMeasuresTaken('Measures');
        self::assertTrue($machine->can($breach, 'assess'), 'with the content the step is open again');
    }
}
