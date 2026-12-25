<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\BusinessProcess;
use App\Entity\CorrectiveAction;
use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A detail page offers a button only to who may use it (edit/delete used to answer "Zugriff verweigert").
 */
final class ActionButtonsByRightTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $organisation;
    private BusinessProcess $process;
    private CorrectiveAction $action;
    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->organisation = (new Tenant())->setCode('btn_' . uniqid())->setName('Buttons');
        $this->em->persist($this->organisation);
        $this->process = (new BusinessProcess())->setName('Auftragsabwicklung')->setDescription('Fixture')->setCriticality('high')->setRto(4)->setRpo(4)->setMtpd(24)->setTenant($this->organisation);
        $this->em->persist($this->process);
        $this->action = (new CorrectiveAction())->setTitle('Ursache beheben')->setDescription('Fixture')
            ->setTenant($this->organisation);
        $this->em->persist($this->action);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        $connection->delete('corrective_actions', ['id' => $this->action->getId()]);
        $connection->delete('business_process', ['id' => $this->process->getId()]);
        foreach ($this->userIds as $id) {
            $connection->delete('users', ['id' => $id]);
        }
        $connection->delete('tenant', ['id' => $this->organisation->getId()]);
        parent::tearDown();
    }

    #[Test]
    public function businessProcessShowsEditToManagersAndDeleteToAdminsOnly(): void
    {
        $id = $this->process->getId();
        $url = '/de/bcm/business-process/' . $id;

        $this->client->loginUser($this->user('ROLE_USER'));
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('a[href$="/edit"]'));
        self::assertCount(0, $page->filter('form[action$="/bcm/business-process/' . $id . '"]'));

        $this->client->loginUser($this->user('ROLE_MANAGER'));
        $page = $this->client->request('GET', $url);
        self::assertCount(1, $page->filter('a[href$="/edit"]'));
        self::assertCount(0, $page->filter('form[action$="/bcm/business-process/' . $id . '"]'));

        $this->client->loginUser($this->user('ROLE_ADMIN'));
        $page = $this->client->request('GET', $url);
        self::assertCount(1, $page->filter('form[action$="/bcm/business-process/' . $id . '"]'));
    }

    #[Test]
    public function correctiveActionShowsDeleteToManagersOnly(): void
    {
        $id = $this->action->getId();
        $url = '/de/corrective-action/' . $id;
        $delete = 'form[action$="/' . $id . '/delete"]';

        $this->client->loginUser($this->user('ROLE_USER'));
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter($delete));

        $this->client->loginUser($this->user('ROLE_MANAGER'));
        $page = $this->client->request('GET', $url);
        self::assertCount(1, $page->filter($delete));
    }

    #[Test]
    public function documentShowOffersEditOnlyToWhoMayEditIt(): void
    {
        $document = (new Document())->setTenant($this->organisation)->setFilename('p.md')->setOriginalFilename('p.md')
            ->setMimeType('text/markdown')->setFileSize(1)->setFilePath('virtual:test')->setCategory('policy')
            ->setStatus('draft')->setUploadedAt(new \DateTimeImmutable());
        $this->em->persist($document);
        $this->em->flush();
        $id = $document->getId();
        $edit = 'a[href$="/document/' . $id . '/edit"]';

        try {
            $this->client->loginUser($this->user('ROLE_TOP_MGMT'));
            $page = $this->client->request('GET', '/de/document/' . $id);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter($edit), "top management may not edit, so it gets no button");
            $this->client->request('GET', '/de/document/' . $id . '/edit');
            self::assertResponseStatusCodeSame(403);

            // The voter: uploader or admin. A manager who did not upload it is refused, so no button either.
            $this->client->loginUser($this->user('ROLE_MANAGER'));
            $page = $this->client->request('GET', '/de/document/' . $id);
            self::assertCount(0, $page->filter($edit));

            $this->client->loginUser($this->user('ROLE_ADMIN'));
            $page = $this->client->request('GET', '/de/document/' . $id);
            self::assertGreaterThan(0, $page->filter($edit)->count());
            $this->client->request('GET', '/de/document/' . $id . '/edit');
            self::assertResponseIsSuccessful();
        } finally {
            $this->em->getConnection()->delete('document', ['id' => $id]);
        }
    }

    #[Test]
    public function correctiveActionEditIsForManagersAndTheResponsibleOnly(): void
    {
        $id = $this->action->getId();
        $edit = '/de/corrective-action/' . $id . '/edit';
        $button = 'a[href$="/' . $id . '/edit"]';

        $this->client->loginUser($this->user('ROLE_USER'));
        $page = $this->client->request('GET', '/de/corrective-action/' . $id);
        self::assertCount(0, $page->filter($button));
        $this->client->request('GET', $edit);
        self::assertResponseStatusCodeSame(403);

        // The one-person organisation: its ISB/CISO/DPO holds a manager role by the hierarchy.
        foreach (['ROLE_MANAGER', 'ROLE_ISB', 'ROLE_CISO'] as $role) {
            $this->client->loginUser($this->user($role));
            $page = $this->client->request('GET', '/de/corrective-action/' . $id);
            self::assertCount(1, $page->filter($button), $role);
            $this->client->request('GET', $edit);
            self::assertResponseIsSuccessful($role);
        }

        $responsible = $this->user('ROLE_USER');
        $this->em->getRepository(CorrectiveAction::class)->find($id)->setResponsiblePersonUser($responsible);
        $this->em->flush();
        $this->client->loginUser($responsible);
        $page = $this->client->request('GET', '/de/corrective-action/' . $id);
        self::assertCount(1, $page->filter($button));
        $this->client->request('GET', $edit);
        self::assertResponseIsSuccessful();
    }

    private function user(string $role): User
    {
        $user = (new User())->setEmail('btn_' . uniqid() . '@example.com')->setFirstName('Btn')->setLastName('Test')
            ->setRoles([$role])->setPassword('hashed_password')->setTenant($this->em->getReference(Tenant::class, $this->organisation->getId()))
            ->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->userIds[] = (int) $user->getId();

        return $user;
    }
}
