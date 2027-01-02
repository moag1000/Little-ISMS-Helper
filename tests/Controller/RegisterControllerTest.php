<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\IsmsRegisterEntry;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RegisterType;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke and isolation tests for the generic ISMS registers (ISO 27001 4.1–7.4).
 */
final class RegisterControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $object) {
            try {
                $found = $this->em->find($object::class, $object->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                }
            } catch (\Throwable) {
                // ignore
            }
        }
        try {
            $this->em->flush();
        } catch (\Throwable) {
            // ignore
        }
        parent::tearDown();
    }

    private function tenant(): Tenant
    {
        $id = uniqid('reg_', true);
        $tenant = new Tenant();
        $tenant->setName('Register ' . $id);
        $tenant->setCode('reg_' . str_replace('.', '', $id));
        $this->em->persist($tenant);
        $this->created[] = $tenant;

        return $tenant;
    }

    /** @param list<string> $roles */
    private function user(Tenant $tenant, array $roles): User
    {
        $user = new User();
        $user->setEmail(uniqid('reg', true) . '@example.com');
        $user->setFirstName('Reg');
        $user->setLastName('User');
        $user->setRoles($roles);
        $user->setPassword('hashed_password');
        $user->setTenant($tenant);
        $user->setIsActive(true);
        $this->em->persist($user);
        $this->created[] = $user;

        return $user;
    }

    private function entry(Tenant $tenant, RegisterType $type, string $title): IsmsRegisterEntry
    {
        $entry = (new IsmsRegisterEntry($type))
            ->setTenant($tenant)
            ->setTitle($title)
            ->setNextReviewDate(new DateTimeImmutable('-1 day'));
        $this->em->persist($entry);
        $this->created[] = $entry;

        return $entry;
    }

    #[Test]
    public function readerSeesOverviewListAndEntry(): void
    {
        $tenant = $this->tenant();
        $user = $this->user($tenant, ['ROLE_USER']);
        $entry = $this->entry($tenant, RegisterType::ISSUE_EXTERNAL, 'Fachkräftemangel');
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/de/register');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/de/register/issue_external');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Fachkräftemangel');

        $this->client->request('GET', '/de/register/entry/' . $entry->getId());
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/de/register/export.csv');
        self::assertResponseIsSuccessful();
    }

    /** Post-quantum view of the crypto inventory on real pages: list, help text and entry, for a reader. */
    #[Test]
    public function cryptoInventoryShowsTheQuantumClassificationAndDeadline(): void
    {
        $tenant = $this->tenant();
        $user = $this->user($tenant, ['ROLE_USER']);
        $classical = $this->entry($tenant, RegisterType::CRYPTO_OBJECT, 'Kundenportal TLS');
        $classical->setReference('RSA-2048')->setRating(5)->setCategory('certificate');
        $hybrid = $this->entry($tenant, RegisterType::CRYPTO_OBJECT, 'VPN-Gateway');
        $hybrid->setReference('X25519MLKEM768')->setCategory('protocol');
        $unknown = $this->entry($tenant, RegisterType::CRYPTO_OBJECT, 'Fachverfahren');
        $unknown->setReference('Hersteller-Verfahren')->setCategory('other');
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/de/register/crypto_object');
        self::assertResponseIsSuccessful();
        $list = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Quantenrisiko', $list);
        self::assertStringContainsString('bis Ende 2030', $list, 'priority 5 = high risk = 2030');
        self::assertStringContainsString('Hybrid', $list);
        self::assertStringContainsString('Nicht eingeordnet', $list, 'an unknown method stays visible');
        self::assertStringContainsString('Welche Verfahren sind klassisch, hybrid oder quantensicher?', $list);
        self::assertStringContainsString('data-crypto-state="partial"', $list);
        self::assertStringContainsString('1 von 3 Einträgen ist nicht eingeordnet', $list);
        self::assertStringContainsString('Was ist zu tun?', $list);

        $this->client->request('GET', '/de/register/entry/' . $classical->getId());
        self::assertResponseIsSuccessful();
        $show = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('aus der Migrationspriorität', $show);
        self::assertStringContainsString('bis Ende 2030', $show);

        $this->client->request('GET', '/de/register/entry/' . $hybrid->getId());
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Frist als Maßstab', (string) $this->client->getResponse()->getContent(), 'a hybrid method owes no migration');

        // the plan as an extract: family and deadline per entry
        $this->client->request('GET', '/de/register/export.csv');
        self::assertResponseIsSuccessful();
        $csv = (string) $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString('Quantenrisiko', $csv);
        self::assertMatchesRegularExpression('/Kundenportal TLS.*Klassisch;2030-12-31/', $csv);
    }

    #[Test]
    public function anEmptyCryptoInventoryIsNoAllClear(): void
    {
        $user = $this->user($this->tenant(), ['ROLE_USER']);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/de/register/crypto_object');
        self::assertResponseIsSuccessful();
        $list = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('data-crypto-state="empty"', $list);
        self::assertStringContainsString('keine Entwarnung', $list);
    }

    #[Test]
    public function otherRegistersShowNoQuantumColumn(): void
    {
        $tenant = $this->tenant();
        $user = $this->user($tenant, ['ROLE_USER']);
        $this->entry($tenant, RegisterType::ISSUE_EXTERNAL, 'Fachkräftemangel')->setReference('RSA-2048');
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/de/register/issue_external');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Quantenrisiko', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function readerCannotCreateEntries(): void
    {
        $tenant = $this->tenant();
        $user = $this->user($tenant, ['ROLE_USER']);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/de/register/role/new');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function managerOpensEveryRegisterForm(): void
    {
        $tenant = $this->tenant();
        $tenant->setActiveModules([...static::getContainer()->get(\App\Service\ModuleConfigurationService::class)->getInstanceDefaultModules(), 'tisax', 'bsi_grundschutz']);
        $manager = $this->user($tenant, ['ROLE_MANAGER']);
        $this->em->flush();
        $this->client->loginUser($manager);

        foreach (RegisterType::cases() as $type) {
            $this->client->request('GET', '/de/register/' . $type->value . '/new');
            self::assertResponseIsSuccessful($type->value);
        }
    }

    #[Test]
    public function tisaxLabelRegisterExistsOnlyWithTheTisaxModule(): void
    {
        $modules = static::getContainer()->get(\App\Service\ModuleConfigurationService::class);
        $without = $this->tenant();
        $without->setActiveModules(array_values(array_diff($modules->getInstanceDefaultModules(), ['tisax'])));
        $with = $this->tenant();
        $with->setActiveModules([...$modules->getInstanceDefaultModules(), 'tisax']);
        $off = $this->user($without, ['ROLE_MANAGER']);
        $on = $this->user($with, ['ROLE_MANAGER']);
        $entry = $this->entry($with, RegisterType::TISAX_LABEL, 'Frankfurt 2026');
        $entry->setCategory('special_data');
        $this->em->flush();

        $this->client->loginUser($off);
        $this->client->request('GET', '/de/register/tisax_label');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/de/register');
        self::assertStringNotContainsString('tisax_label', (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($on);
        $crawler = $this->client->request('GET', '/de/register/tisax_label');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Frankfurt 2026', (string) $this->client->getResponse()->getContent());
        $crawler = $this->client->request('GET', '/de/register/tisax_label/new');
        self::assertCount(12, $crawler->filter('select[name$="[category]"] option:not([value=""])'));
        self::assertStringContainsString('Strictly confidential (AL 3)', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/de/register');
        self::assertStringContainsString('tisax_label', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/de/register/entry/' . $entry->getId());
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Datenschutz', $content, 'special data is assessed against the data protection catalogue');
        self::assertStringContainsString('Data (AL 2)', $content, 'special data brings the label Data');
    }

    /** #1702: an entry without its required fields is shown as incomplete and cannot be confirmed as "checked, current". */
    #[Test]
    public function incompleteEntryCannotBeConfirmedAsReviewed(): void
    {
        $modules = static::getContainer()->get(\App\Service\ModuleConfigurationService::class);
        $tenant = $this->tenant();
        $tenant->setActiveModules([...$modules->getInstanceDefaultModules(), 'tisax']);
        $manager = $this->user($tenant, ['ROLE_MANAGER']);
        $entry = $this->entry($tenant, RegisterType::TISAX_LABEL, 'Ohne Scope-ID');
        $this->em->flush();
        self::assertTrue($entry->isIncomplete());

        $this->client->loginUser($manager);
        $this->client->request('GET', '/de/register/entry/' . $entry->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action$="/reviewed"]');

        $token = 'review-token-' . $entry->getId();
        $session = $this->client->getRequest()->getSession();
        $session->set('_csrf/register_reviewed_' . $entry->getId(), $token);
        $session->save();
        $this->client->request('POST', '/de/register/entry/' . $entry->getId() . '/reviewed', ['_token' => $token]);
        $this->em->clear();
        $fresh = $this->em->find(IsmsRegisterEntry::class, $entry->getId());
        self::assertNull($fresh->getLastReviewedAt(), 'the confirmation is refused');
    }

    #[Test]
    public function entryOfAnotherOrganisationIsNotFound(): void
    {
        $own = $this->tenant();
        $foreign = $this->tenant();
        $manager = $this->user($own, ['ROLE_MANAGER']);
        $entry = $this->entry($foreign, RegisterType::LEGAL_REQUIREMENT, 'NIS2UmsuCG');
        $this->em->flush();
        $this->client->loginUser($manager);

        $this->client->request('GET', '/de/register/entry/' . $entry->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /** CBOM upload: creates the inventory entries once, a second upload adds nothing, readers may not upload. */
    #[Test]
    public function aCbomUploadFillsTheCryptoInventoryOnce(): void
    {
        $tenant = $this->tenant();
        $manager = $this->user($tenant, ['ROLE_MANAGER']);
        $reader = $this->user($tenant, ['ROLE_USER']);
        $this->em->flush();
        $expires = (new \DateTimeImmutable('today +2 months'))->format('Y-m-d');
        $bom = json_encode(['bomFormat' => 'CycloneDX', 'specVersion' => '1.6', 'components' => [
            ['type' => 'cryptographic-asset', 'bom-ref' => 'a', 'name' => 'RSA', 'cryptoProperties' => ['assetType' => 'algorithm', 'algorithmProperties' => ['parameterSetIdentifier' => '2048']]],
            ['type' => 'cryptographic-asset', 'bom-ref' => 'c', 'name' => 'portal.example', 'cryptoProperties' => ['assetType' => 'certificate', 'certificateProperties' => ['signatureAlgorithmRef' => 'a', 'notValidAfter' => $expires . 'T00:00:00Z']]],
            ['type' => 'library', 'name' => 'openssl'],
        ]], JSON_THROW_ON_ERROR);
        $path = tempnam(sys_get_temp_dir(), 'cbom');
        file_put_contents($path, $bom);

        $upload = function () use ($path): void {
            $token = 'cbom-token';
            $session = $this->client->getRequest()->getSession();
            $session->set('_csrf/register_cbom', $token);
            $session->save();
            $this->client->request('POST', '/de/register/crypto_object/cbom', ['_token' => $token], [
                'cbom' => new \Symfony\Component\HttpFoundation\File\UploadedFile($path, 'cbom.json', 'application/json', null, true),
            ]);
        };

        // a reader is refused
        $this->client->loginUser($reader);
        $this->client->request('GET', '/de/register/crypto_object');
        self::assertSelectorNotExists('input[name="cbom"]', 'no upload form for a read-only role');
        $upload();
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->loginUser($manager);
        $this->client->request('GET', '/de/register/crypto_object');
        self::assertSelectorExists('input[name="cbom"]');
        $upload();
        self::assertResponseRedirects();
        $entries = $this->em->getRepository(IsmsRegisterEntry::class)->findBy(['tenant' => $tenant, 'type' => RegisterType::CRYPTO_OBJECT]);
        foreach ($entries as $created) {
            $this->created[] = $created;
        }
        self::assertCount(1, $entries, 'the certificate carries its method, the plain library is skipped');
        $certificate = array_values(array_filter($entries, static fn ($e) => $e->getTitle() === 'portal.example'))[0];
        self::assertSame('RSA 2048', $certificate->getReference());
        self::assertSame('certificate', $certificate->getCategory());
        self::assertSame($expires, $certificate->getNextReviewDate()?->format('Y-m-d'), 'the certificate is reviewed when it expires, not a year later');

        $upload();
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(IsmsRegisterEntry::class)->findBy(['tenant' => $tenant, 'type' => RegisterType::CRYPTO_OBJECT]), 'the same file twice adds nothing');

        file_put_contents($path, 'not json');
        $upload();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Die Datei ist kein gültiges JSON.');
        unlink($path);
    }

    /** A crypto entry can link to a risk, and the risk page then shows it with its migration date (BSI-Leitlinie PQC 4.5). */
    #[Test]
    public function aRiskPageShowsTheCryptoObjectsLinkedToIt(): void
    {
        $modules = static::getContainer()->get(\App\Service\ModuleConfigurationService::class);
        $tenant = $this->tenant();
        $tenant->setActiveModules([...$modules->getInstanceDefaultModules(), 'risks']);
        $manager = $this->user($tenant, ['ROLE_MANAGER']);
        $risk = (new \App\Entity\Risk())->setTenant($tenant)->setTitle('Quantenrisiko Kundenportal')->setCategory('strategic')->setDescription('Quantenrisiko')->setProbability(3)->setImpact(3)->setResidualProbability(3)->setResidualImpact(3);
        $this->em->persist($risk);
        $this->created[] = $risk;
        $this->em->flush();
        $entry = $this->entry($tenant, RegisterType::CRYPTO_OBJECT, 'Kundenportal TLS');
        $entry->setReference('RSA-2048')->setRating(5)->setCategory('certificate');
        $entry->replaceLinks('risk', [(int) $risk->getId()]);
        $this->em->flush();
        self::assertContains('risk', RegisterType::CRYPTO_OBJECT->linkFields());

        $this->client->loginUser($manager);
        $this->client->request('GET', '/de/risk/' . $risk->getId());
        self::assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Kundenportal TLS', $page);
        self::assertStringContainsString('bis Ende 2030', $page, 'the migration date is part of the risk page');
    }
}
