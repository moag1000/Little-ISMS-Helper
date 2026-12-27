<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1657: the menu offered a person links their role is refused at (403): asset, incident and risk
 * "new" for the auditor, compliance assistants, audit programmes, … The menu now asks the same
 * `#[IsGranted]` rules as the route. The test reads the menu a role really gets and matches every
 * link against the router: the page behind it must not be refused by its own rules.
 */
final class MenuLinksFollowTheRouteRulesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $container = static::getContainer();
        $modules = $this->createStub(ModuleConfigurationService::class);
        $modules->method('isModuleActive')->willReturn(true);
        $modules->method('isModuleActiveForTenant')->willReturn(true);
        $container->set(ModuleConfigurationService::class, $modules);
        $this->em = $container->get(EntityManagerInterface::class);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function roles(): iterable
    {
        yield 'user' => [['ROLE_USER']];
        yield 'auditor' => [['ROLE_AUDITOR']];
        yield 'manager' => [['ROLE_MANAGER']];
    }

    /** @param list<string> $roles */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function everyMenuLinkOpensForTheRole(array $roles): void
    {
        $uid = uniqid('menu_', true);
        $tenant = (new Tenant())->setName('Menu ' . $uid)->setCode('mn_' . substr($uid, -10));
        $this->em->persist($tenant);
        $user = (new User())->setEmail($uid . '@example.com')->setFirstName('M')->setLastName('N')
            ->setRoles($roles)->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);

        // The menu and the start pages: every link on them must open for the role.
        $hrefs = [];
        foreach (['/en/my-day', '/en/welcome', '/en/dashboard', '/en/soa'] as $page) {
            $crawler = $this->client->request('GET', $page);
            if ($this->client->getResponse()->isSuccessful()) {
                foreach ($crawler->filter('a[href^="/en/"]')->each(static fn ($a): string => (string) $a->attr('href')) as $href) {
                    if (str_contains($href, 'logout')) {
                        continue;
                    }
                    $hrefs[$href] = $page;
                }
            }
        }
        self::assertNotEmpty($hrefs, 'the pages have links');
        $source = $hrefs;
        $hrefs = array_keys($hrefs);

        $refused = [];
        foreach ($hrefs as $href) {
            $this->client->request('GET', $href);
            if ($this->client->getResponse()->getStatusCode() === 403) {
                $refused[] = $href . ' (on ' . $source[$href] . ')';
            }
        }
        self::assertSame([], $refused, 'menu links the role is refused at');
    }
}
