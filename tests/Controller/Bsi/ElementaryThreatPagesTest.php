<?php

declare(strict_types=1);

namespace App\Tests\Controller\Bsi;

use App\Command\LoadElementaryThreatsCommand;
use App\Entity\Asset;
use App\Entity\ElementaryThreat;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RiskStatus;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * BSI 200-3 threat overview on the real pages: the object list counts assessed threats, the object page marks
 * the threat a risk names as assessed and offers "create risk" (prefilled) for the others, a foreign object is 404,
 * and the risk form carries the threat only with the BSI module.
 */
final class ElementaryThreatPagesTest extends WebTestCase
{
    #[Test]
    public function overviewShowsAssessedAndOpenThreatsAndTheRiskLinkPrefills(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get(LoadElementaryThreatsCommand::class)->loadThreats(true);
        $modules = [...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'risks', 'assets', 'bsi_grundschutz'];

        $uid = str_replace('.', '', uniqid('thr', true));
        $tenant = $this->tenant($em, 'T ' . $uid, 't_' . $uid, $modules);
        $other = $this->tenant($em, 'O ' . $uid, 'o_' . $uid, $modules);
        $user = (new User())->setEmail('thr_' . $uid . '@example.com')->setFirstName('T')->setLastName('H')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $asset = $this->asset($em, 'Portal ' . $uid, $tenant);
        $foreign = $this->asset($em, 'Fremd ' . $uid, $other);

        $fire = $em->getRepository(ElementaryThreat::class)->findOneBy(['threatId' => 'G 0.1']);
        self::assertInstanceOf(ElementaryThreat::class, $fire);
        $risk = (new Risk())->setTenant($tenant)->setTitle('Brand ' . $uid)->setCategory('operational')
            ->setDescription('d')->setProbability(3)->setImpact(4)->setStatus(RiskStatus::Assessed)
            ->setAsset($asset)->setElementaryThreat($fire);
        $em->persist($risk);
        $em->flush();
        $total = $em->getRepository(ElementaryThreat::class)->count([]);

        $client->loginUser($user);

        $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Portal ' . $uid);
        $this->assertSelectorTextContains('body', '1 / ' . $total);
        $this->assertStringNotContainsString('Fremd ' . $uid, (string) $client->getResponse()->getContent());

        $crawler = $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen?asset=' . $asset->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', '1 of ' . $total . ' threats assessed');
        $this->assertSelectorTextContains('body', 'Brand ' . $uid);
        $this->assertCount($total - 1, $crawler->filter('a:contains("Create risk")'), 'every threat without a risk offers one');

        $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen?asset=' . $foreign->getId());
        $this->assertResponseStatusCodeSame(404);

        // The offered link opens the risk form with threat, object and title filled in.
        $other_threat = $em->getRepository(ElementaryThreat::class)->findOneBy(['threatId' => 'G 0.8']);
        $crawler = $client->request('GET', '/en/risk/new?fromAsset=' . $asset->getId() . '&fromElementaryThreat=' . $other_threat->getId());
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('G 0.8', (string) $crawler->filter('input[name="risk[title]"]')->attr('value'));
        $this->assertStringContainsString('Portal ' . $uid, (string) $crawler->filter('input[name="risk[title]"]')->attr('value'));
        $this->assertSame((string) $other_threat->getId(), $crawler->filter('select[name="risk[elementaryThreat]"] option[selected]')->attr('value'));

        // "Record as irrelevant" opens the register form prefilled; saving turns the row from open into irrelevant.
        $crawler = $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen?asset=' . $asset->getId());
        $this->assertSame($total - 1, $crawler->filter('a:contains("Record as irrelevant")')->count());
        $crawler = $client->request('GET', '/en/register/bsi_threat_irrelevant/new?asset=' . $asset->getId() . '&threat=' . $other_threat->getId());
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('G 0.8', (string) $crawler->filter('input[name$="[title]"]')->attr('value'));
        $this->assertSame('g_0_8', $crawler->filter('select[name$="[category]"] option[selected]')->attr('value'));
        $form = $crawler->filter('main button[type="submit"]')->last()->form();
        $form->setValues([$crawler->filter('textarea[name$="[description]"]')->attr('name') => 'Kein Gelände in Gewässernähe']);
        $client->submit($form);
        $this->assertResponseRedirects();

        $crawler = $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen?asset=' . $asset->getId());
        $this->assertSelectorTextContains('body', '1 of ' . $total . ' threats assessed, 1 recorded as irrelevant');
        $this->assertSame($total - 2, $crawler->filter('a:contains("Record as irrelevant")')->count());
        $this->assertCount(1, $crawler->filter('a:contains("Irrelevant")'));

        // A foreign asset id prefills nothing: no link, no title.
        $crawler = $client->request('GET', '/en/register/bsi_threat_irrelevant/new?asset=' . $foreign->getId() . '&threat=' . $other_threat->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSame('', (string) $crawler->filter('input[name$="[title]"]')->attr('value'));
    }

    #[Test]
    public function withoutTheBsiModuleThePagesAreGoneAndTheRiskFormHasNoThreatField(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $modules = array_values(array_diff(
            [...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'risks', 'assets'],
            ['bsi_grundschutz'],
        ));
        $uid = str_replace('.', '', uniqid('thn', true));
        $tenant = $this->tenant($em, 'N ' . $uid, 'n_' . $uid, $modules);
        $user = (new User())->setEmail('thn_' . $uid . '@example.com')->setFirstName('T')->setLastName('N')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $client->request('GET', '/en/bsi-grundschutz-gefaehrdungen');
        $this->assertResponseRedirects('/en/dashboard');

        $crawler = $client->request('GET', '/en/risk/new');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('select[name="risk[elementaryThreat]"]'));
    }

    /** @param list<string> $modules */
    private function tenant(EntityManagerInterface $em, string $name, string $code, array $modules): Tenant
    {
        $tenant = (new Tenant())->setName($name)->setCode($code);
        $tenant->setActiveModules($modules);
        $em->persist($tenant);

        return $tenant;
    }

    private function asset(EntityManagerInterface $em, string $name, Tenant $tenant): Asset
    {
        $asset = (new Asset())->setName($name)->setAssetType('application')->setDescription('d')->setTenant($tenant)
            ->setConfidentialityValue(4)->setIntegrityValue(3)->setAvailabilityValue(2);
        $em->persist($asset);

        return $asset;
    }
}
