<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * #1597: the bulk-action bar offers an action only when the person's POST to its route is not refused by
 * role. Discovered from the router, not listed: every `…/bulk-delete`, `…/bulk-status-change` and
 * `…/bulk-export` route; the bar is rendered for its list path as each role, and a button it carries must
 * not meet a 403 on the POST.
 */
final class BulkActionBarOffersOnlyAllowedActionsTest extends WebTestCase
{
    /** Route-path suffix → the button the bar renders (data-action of _bulk_action_bar.html.twig). */
    private const array BUTTON = [
        '/bulk-delete' => 'bulk-actions#bulkDelete',
        '/bulk-export' => 'bulk-actions#bulkExport',
        '/bulk-status-change' => 'bulk-actions#bulkStatusChange',
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    #[Test]
    public function noRoleIsOfferedABulkActionItsRouteRefuses(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(5));
        $tenant = (new Tenant())->setName('BAB ' . $id)->setCode('bab_' . $id);
        $em->persist($tenant);
        $em->flush();
        $users = [];
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_ADMIN'] as $role) {
            $user = (new User())
                ->setEmail('bab-' . strtolower($role) . '-' . $id . '@example.test')
                ->setFirstName('Bea')
                ->setLastName('Bar')
                ->setRoles([$role])
                ->setPassword('hashed')
                ->setTenant($tenant)
                ->setIsActive(true);
            $em->persist($user);
            $users[$role] = $user;
        }
        $em->flush();

        $container = static::getContainer();
        $twig = $container->get('twig');
        $requests = $container->get('request_stack');
        $request = Request::create('/de/risk');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests->push($request);
        $checked = 0;
        $failures = [];
        foreach ($users as $role => $user) {
            $container->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
            foreach ($this->bulkRoutes() as $name => [$path, $suffix]) {
                $listPath = substr($path, 0, -strlen($suffix));
                $html = $twig->render('_components/_bulk_action_bar.html.twig', [
                    'actions' => ['delete', 'export', 'status_change'],
                    'endpoint' => $listPath,
                ]);
                if (!str_contains($html, self::BUTTON[$suffix])) {
                    continue; // the bar does not offer it to this role
                }
                ++$checked;
                $this->client->loginUser($user);
                $this->client->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X-Requested-With' => 'XMLHttpRequest'], '{"ids":[]}');
                // A 403 for a missing CSRF token or an inactive module is no refusal by role; only these two are.
                $body = (string) $this->client->getResponse()->getContent();
                if ($this->client->getResponse()->getStatusCode() === 403
                    && (str_contains($body, 'Access Denied') || str_contains($body, 'read_only_role'))) {
                    $failures[] = sprintf('the bar offers %s to %s for %s but POST %s answers 403', $suffix, $role, $listPath, $name);
                }
            }
        }

        self::assertGreaterThan(20, $checked, 'hardly any bar action was checked — the discovery changed');
        self::assertSame([], $failures);
    }

    /** @return iterable<string, array{string, string}> route name → [path with locale "de", suffix] */
    private function bulkRoutes(): iterable
    {
        $router = static::getContainer()->get(RouterInterface::class);
        foreach ($router->getRouteCollection() as $name => $route) {
            if ($route->getMethods() !== ['POST']) {
                continue;
            }
            $path = str_replace('{_locale}', 'de', $route->getPath());
            foreach (array_keys(self::BUTTON) as $suffix) {
                if (str_ends_with($path, $suffix) && !str_contains($path, '{')) {
                    yield (string) $name => [$path, $suffix];
                }
            }
        }
    }
}
