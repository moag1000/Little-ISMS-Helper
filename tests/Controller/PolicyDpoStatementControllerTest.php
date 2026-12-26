<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Document;
use App\Entity\DocumentSection;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The DSB statement on a policy with privacy text: given by the assigned officer, advice only, shown on the document page. */
final class PolicyDpoStatementControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $organisation;
    private Document $document;
    /** @var list<int> */
    private array $userIds = [];
    private int $sectionId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->organisation = (new Tenant())->setCode('dpo_' . uniqid())->setName('Statement');
        $this->em->persist($this->organisation);
        $this->document = (new Document())->setFilename('f.md')->setOriginalFilename('Mitarbeiterrichtlinie')->setMimeType('text/markdown')
            ->setFileSize(10)->setFilePath('virtual:test')->setUploadedAt(new \DateTimeImmutable())->setCategory('policy')->setStatus('in_review')->setPolicyBody('Datenschutz gilt.')->setTenant($this->organisation);
        $this->em->persist($this->document);
        $this->em->flush();
        $section = (new DocumentSection())->setDocument($this->document)->setSectionKey('data_protection')->setContentSnapshot('Datenschutz gilt.')->setTenant($this->organisation);
        $this->em->persist($section);
        $this->em->flush();
        $this->sectionId = (int) $section->getId();
        $this->document->setUploadedBy($this->user('ROLE_DPO'));
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        $connection->update('document', ['uploaded_by_id' => null, 'dpo_statement_by_id' => null], ['id' => $this->document->getId()]);
        $connection->delete('document_section', ['id' => $this->sectionId]);
        $connection->delete('document', ['id' => $this->document->getId()]);
        foreach ($this->userIds as $id) {
            $connection->delete('users', ['id' => $id]);
        }
        $connection->delete('tenant', ['id' => $this->organisation->getId()]);
        parent::tearDown();
    }

    #[Test]
    public function theOfficerGivesTheStatementAndOthersCannot(): void
    {
        $url = '/de/document/' . $this->document->getId();

        $this->client->loginUser($this->user('ROLE_MANAGER'));
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#dpo-statement'), 'the card shows the open statement');
        self::assertCount(0, $page->filter('#dpo-statement form'), 'a manager has no form');

        $this->client->loginUser($this->user('ROLE_ADMIN'));
        $this->client->request('POST', $url . '/dpo-statement', ['statement' => 'ok', '_token' => 'x']);
        self::assertResponseStatusCodeSame(403, 'admins do not inherit ROLE_DPO');

        $this->client->loginUser($this->user('ROLE_DPO'));
        $page = $this->client->request('GET', $url);
        $token = (string) $page->filter('#dpo-statement input[name=_token]')->attr('value');
        $this->client->request('POST', $url . '/dpo-statement', ['statement' => 'Datenschutzrechtlich vertretbar.', '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403, 'CSRF is checked');

        $this->client->request('POST', $url . '/dpo-statement', ['statement' => 'Datenschutzrechtlich vertretbar.', '_token' => $token]);
        self::assertResponseRedirects();

        $this->em->clear();
        $document = $this->em->find(Document::class, $this->document->getId());
        self::assertSame('Datenschutzrechtlich vertretbar.', $document?->getDpoStatement());
        self::assertSame('in_review', $document?->getStatus(), 'the statement approves nothing');
    }

    private function user(string $role): User
    {
        $user = (new User())->setEmail('dpo_' . uniqid() . '@example.com')->setFirstName('Dsb')->setLastName('Test')
            ->setRoles([$role])->setPassword('hashed_password')->setTenant($this->em->getReference(Tenant::class, $this->organisation->getId()))
            ->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->userIds[] = (int) $user->getId();

        return $user;
    }
}
