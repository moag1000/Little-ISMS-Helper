<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * A form that cannot be sent is a dead page. Every "new" page that opens without a record carries a
 * form with a way to send it. The pages are found through the router, so a new page is covered
 * without being listed here.
 */
final class NewFormsHaveSubmitButtonTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('nf', true));
        $this->tenant = (new Tenant())->setName('NF ' . $uid)->setCode('nf_' . $uid);
        $this->tenant->setActiveModules(array_keys(static::getContainer()->get(ModuleConfigurationService::class)->getAllModules()));
        $this->em->persist($this->tenant);
        $user = (new User())->setEmail('nf_' . $uid . '@example.com')->setFirstName('N')->setLastName('F')
            ->setRoles(['ROLE_SUPER_ADMIN'])->setPassword('hashed_password')->setTenant($this->tenant)->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        try {
            $conn->executeStatement('DELETE FROM users WHERE tenant_id = ?', [$this->tenant->getId()]);
            $conn->delete('tenant', ['id' => $this->tenant->getId()]);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    #[Test]
    public function everyNewPageWithAFormCanBeSent(): void
    {
        $router = static::getContainer()->get(RouterInterface::class);
        $withoutButton = [];
        $opened = 0;
        foreach ($router->getRouteCollection() as $name => $route) {
            $path = str_replace('{_locale}', 'de', $route->getPath());
            $methods = $route->getMethods();
            if (!str_ends_with($path, '/new') || str_contains($path, '{') || str_starts_with($path, '/api')
                || ($methods !== [] && !\in_array('GET', $methods, true))) {
                continue;
            }
            $page = $this->client->request('GET', $path);
            if ($this->client->getResponse()->getStatusCode() !== 200) {
                continue;
            }
            // Only the page's own Symfony form: it carries fields named like `risk[title]`.
            $forms = $page->filter('form')->reduce(
                static fn ($f): bool => strtolower((string) $f->attr('method')) === 'post'
                    && $f->filter('input[name*="["]:not([type="hidden"]), select[name*="["], textarea[name*="["]')->count() > 0,
            );
            if ($forms->count() === 0) {
                continue;
            }
            ++$opened;
            foreach ($forms as $form) {
                $own = new \Symfony\Component\DomCrawler\Crawler($form);
                if ($own->filter('button[type="submit"], input[type="submit"], button:not([type])')->count() === 0) {
                    $withoutButton[] = $name . ' ' . $path;
                    break;
                }
            }
        }

        self::assertGreaterThan(10, $opened, 'The walk found almost no form page; the route filter no longer matches.');
        self::assertSame([], $withoutButton, 'These new pages have a form but no way to send it.');
    }
}
