<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Bsi\GsppProfiles;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The requirement list of Grundschutz++ filters by BSI profile; other frameworks ignore the parameter. */
final class ComplianceRequirementProfileFilterTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $user;
    private ComplianceFramework $gspp;
    private string $inProfileId;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->em->beginTransaction();

        $unique = uniqid('', true);
        $tenant = (new Tenant())->setName('T ' . $unique)->setCode('t_' . $unique);
        $this->em->persist($tenant);
        $this->user = (new User())->setEmail($unique . '@example.com')->setFirstName('A')->setLastName('B')
            ->setRoles(['ROLE_USER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($this->user);

        $this->gspp = $this->em->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'BSI-GSPP'])
            ?? (new ComplianceFramework())->setCode('BSI-GSPP')->setName('GS++')->setVersion('1')->setApplicableIndustry('all')
                ->setRegulatoryBody('BSI')->setMandatory(false)->setActive(true);
        $this->em->persist($this->gspp);

        $profiles = static::getContainer()->get(GsppProfiles::class);
        self::assertInstanceOf(GsppProfiles::class, $profiles);
        $web = $profiles->requirementIds('webserver');
        self::assertNotNull($web);
        $this->inProfileId = $web[0];
        $outside = array_values(array_diff($profiles->requirementIds('lieferkette') ?? [], $web))[0];

        foreach ([$this->inProfileId => 'Im Profil Webserver', $outside => 'Ausserhalb des Profils'] as $id => $title) {
            $row = $this->em->getRepository(ComplianceRequirement::class)->findOneBy(['framework' => $this->gspp, 'requirementId' => $id])
                ?? (new ComplianceRequirement())->setFramework($this->gspp)->setRequirementId($id)->setDescription('x')
                    ->setCategory('t')->setPriority('high')->setRequirementType('detailed');
            $row->setTitle($title);
            $this->em->persist($row);
        }
        $this->em->flush();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    #[Test]
    public function profile_filter_keeps_only_requirements_of_the_profile(): void
    {
        $this->client->loginUser($this->user);
        $url = '/en/compliance/requirement?framework=' . $this->gspp->getId();

        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Ausserhalb des Profils', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('id="profile"', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', $url . '&profile=webserver');
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Im Profil Webserver', $html);
        self::assertStringNotContainsString('Ausserhalb des Profils', $html);
    }

    #[Test]
    public function unknown_profile_shows_nothing_instead_of_everything(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/en/compliance/requirement?framework=' . $this->gspp->getId() . '&profile=gibt-es-nicht');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Im Profil Webserver', (string) $this->client->getResponse()->getContent());
    }
}
