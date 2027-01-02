<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;

/**
 * #1829: an action link ("new", "edit", "quick capture") that the page offers must open for the person who sees it.
 * {@see ActionOfferedOnlyWhereRouteAllowsTest} compares a template's role condition with the route's role; this test
 * turns it round and asks the application: every list page of the application is rendered for a manager (to prove the search) and each reader role, and every
 * link to a "new", "edit" or "quick" page found there is followed. A 403 means the page offered what it refuses.
 * (Pages are rendered without records: what a row offers is covered by the same `url_accessible()` check, the list
 * pages show the header and empty-state actions.)
 */
final class OfferedActionsOpenForTheViewerTest extends WebTestCase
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

    /** @return iterable<string, array{string, int}> role and the least number of offered actions the search must find */
    public static function readerRoles(): iterable
    {
        // the manager proves the discovery: he is offered many actions, so a reader's few are not an empty search
        yield 'manager' => ['ROLE_MANAGER', 40];
        yield 'auditor' => ['ROLE_AUDITOR', 0];
        yield 'top management' => ['ROLE_TOP_MGMT', 0];
        yield 'function owner' => ['ROLE_FUNCTION_OWNER', 0];
    }

    #[Test]
    #[DataProvider('readerRoles')]
    public function everyOfferedNewEditOrQuickLinkOpens(string $role, int $atLeast): void
    {
        $id = uniqid('offer_', true);
        $tenant = (new Tenant())->setName('Offer ' . $id)->setCode('offer_' . str_replace('.', '', $id));
        $this->em->persist($tenant);
        $this->created[] = $tenant;
        $user = (new User())
            ->setEmail($id . '@example.com')
            ->setFirstName('Offer')
            ->setLastName('Viewer')
            ->setRoles([$role])
            ->setPassword('hashed_password')
            ->setTenant($tenant)
            ->setIsActive(true);
        $this->em->persist($user);
        $this->created[] = $user;
        $this->em->flush();
        $this->client->loginUser($user);

        $pages = $this->listPages();
        self::assertGreaterThan(30, \count($pages), 'page discovery found too few list pages — the discovery is broken');

        $checked = 0;
        $refused = [];
        $followed = [];
        foreach ($pages as $page) {
            $this->client->request('GET', $page);
            if (!$this->client->getResponse()->isSuccessful()) {
                continue;
            }
            $crawler = new Crawler($this->client->getResponse()->getContent() ?: '', 'http://localhost' . $page);
            foreach ($crawler->filter('a[href^="/"]')->each(static fn (Crawler $a): string => (string) $a->attr('href')) as $href) {
                $path = (string) parse_url($href, PHP_URL_PATH);
                if (preg_match('~/(new|edit|quick)(/|$)|/new[-_]quick|/quick[-_]~', $path) !== 1 || isset($followed[$path])) {
                    continue;
                }
                $followed[$path] = true;
                ++$checked;
                $this->client->request('GET', $path);
                if ($this->client->getResponse()->getStatusCode() === 403) {
                    $refused[] = sprintf('%s offers %s, which answers 403', $page, $path);
                }
            }
        }

        self::assertGreaterThanOrEqual($atLeast, $checked, 'too few offered actions found for ' . $role . ' — the discovery is broken');
        self::assertSame([], $refused, "Offered actions that the viewer is refused (offer them through url_accessible()):\n" . implode("\n", $refused));
    }

    /** @return list<string> every list page without a record or a parameter */
    private function listPages(): array
    {
        $router = static::getContainer()->get(RouterInterface::class);
        $pages = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $methods = $route->getMethods();
            if (!str_ends_with($name, '_index') || ($methods !== [] && !\in_array('GET', $methods, true))) {
                continue;
            }
            $path = $route->getPath();
            if (str_starts_with($path, '/admin') || str_starts_with($path, '/api') || str_starts_with($path, '/_')) {
                continue;
            }
            $path = str_replace('{_locale}', 'de', $path);
            if (str_contains($path, '{')) {
                continue;
            }
            $pages[] = $path;
        }
        sort($pages);

        return array_values(array_unique($pages));
    }
}
