<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use App\EventSubscriber\ReadOnlyRoleSubscriber;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * R1 (Welle 13, T4/T5/T8 of the ninth assessment): the router sweep as every role, not only as an administrator
 * who holds every persona.
 *
 *  1. Every route of App\Controller gets a URL (RouteTargets). The sweep fails with the *list* of routes it cannot
 *     reach, never silently: NOT_REACHED names the reviewed exceptions with the reason, and is empty today.
 *  2. GET changes nothing, whoever calls it (USER, AUDITOR, MANAGER, ADMIN, SUPER_ADMIN): a page view that writes
 *     only under one role was invisible to the administrator sweep.
 *  3. A role below the route's requirement is refused: with the CSRF attribute check taken out of the cycle, so
 *     the call reaches its role check, a USER/AUDITOR/MANAGER/ADMIN who lacks the declared role (class and method
 *     `#[IsGranted('ROLE_…')]`, the `^/…/admin` access_control rule) gets no page (2xx) and writes nothing. A
 *     reviewer role (auditor, group CISO, konzern auditor, top management) on a write verb is refused wherever
 *     ReadOnlyRoleSubscriber says the route is restricted and the action is not built for reviewers.
 *     Only routes expected to refuse are called this way: nothing that is allowed to run is sent without a token.
 *  4. A record of another organisation is untouched: an administrator of organisation A calls every route that
 *     takes a record, with the id of a record of organisation B, CSRF check off. The response must not carry B's
 *     marker and the call writes nothing (the TenantFilter skips `User`, so these are the routes where only the
 *     action's own scope check keeps B's people out).
 *
 * A POST carries a body (`sweep=1` plus the form names the controller uses): a form built with
 * `csrf_protection => false` would otherwise stay green because an empty body never submits it. This is best effort
 * (a body that validates is the controller's business); Gate 65 stays the rule, this is the counter-check.
 */
final class RoleMatrixRouteSweepTest extends WebTestCase
{
    private const float MIN_REACHED = 0.95;

    /**
     * Routes the sweep cannot build a URL for, with the reason. Empty: every route is reached since R1.
     *
     * @var array<string, string>
     */
    private const array NOT_REACHED = [];

    /** GET routes no role sweep calls (they end the session the sweep runs in). */
    private const array NOT_CALLED = ['app_logout' => 'ends the session', 'logout' => 'ends the session'];

    /**
     * GET routes that write on purpose for the named role, with the reason (the administrator sweep has its own list
     * in CsrfRouteSweepTest::GET_WRITES / the `@get-write-ok` marker).
     *
     * @var array<string, string>
     */
    private const array GET_WRITES = [];

    /**
     * Foreign-record routes that are known to write, with the reason, until their fix is merged. A listed route that no
     * longer writes fails the test (remove the line): the list can only shrink.
     *
     * @var array<string, string>
     */
    private const array FOREIGN_KNOWN = [
        'app_workflow_start' => 'R1 found: startWorkflow() takes any entity id, the TenantFilter hides the foreign record and the approval chain is written for the caller (hotfix open)',
    ];

    /** Minimum number of routes the refusal sweep has to find per role (a floor against a broken expectation reader). */
    private const array MIN_REFUSALS = ['ROLE_USER' => 20, 'ROLE_AUDITOR' => 20, 'ROLE_MANAGER' => 20, 'ROLE_ADMIN' => 5, 'ROLE_SUPER_ADMIN' => 1, 'ROLE_GROUP_CISO' => 20, 'ROLE_KONZERN_AUDITOR' => 20, 'ROLE_TOP_MGMT' => 20];

    private const array ROLES = [
        'USER' => 'ROLE_USER',
        'AUDITOR' => 'ROLE_AUDITOR',
        'MANAGER' => 'ROLE_MANAGER',
        'ADMIN' => 'ROLE_ADMIN',
        'SUPER_ADMIN' => 'ROLE_SUPER_ADMIN',
    ];

    private const array REVIEWERS = [
        'AUDITOR' => 'ROLE_AUDITOR',
        'GROUP_CISO' => 'ROLE_GROUP_CISO',
        'KONZERN_AUDITOR' => 'ROLE_KONZERN_AUDITOR',
        'TOP_MGMT' => 'ROLE_TOP_MGMT',
    ];

    /** Mirror of ReadOnlyRoleSubscriber::REVIEWER_ATTRIBUTES: an action that names one is built for reviewers. */
    private const array REVIEWER_ATTRIBUTES = ['ROLE_AUDITOR', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR', 'ADMIN_HOLDING_READ', 'ROLE_TOP_MGMT'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->client->catchExceptions(true);
    }

    /** @return iterable<string, array{string}> */
    public static function roles(): iterable
    {
        foreach (self::ROLES as $label => $role) {
            yield $label => [$role];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function reviewers(): iterable
    {
        foreach (self::REVIEWERS as $label => $role) {
            yield $label => [$role];
        }
    }

    #[Test]
    public function everyRouteGetsAUrl(): void
    {
        [$tenant] = $this->organisation('reach', ['ROLE_ADMIN']);
        $targets = $this->targets($tenant);
        $routes = $targets->appRoutes();
        $unreached = [];
        foreach ($routes as $name => $target) {
            $url = $targets->url($name, $target);
            if ($url['url'] === null && !isset(self::NOT_REACHED[$name])) {
                $unreached[] = (string) $url['skipped'];
            }
        }
        $reached = count($routes) - count($unreached);

        self::assertGreaterThan(1000, count($routes), 'route discovery broke');
        self::assertGreaterThanOrEqual(
            (int) (count($routes) * self::MIN_REACHED),
            $reached,
            sprintf("Sweep reaches %d of %d routes (%.1f %%), the rest:\n%s", $reached, count($routes), 100 * $reached / count($routes), implode("\n", $unreached)),
        );
        self::assertSame([], $unreached, sprintf("%d of %d routes cannot be reached by the sweep (add the record to RouteTargets, or list the route in NOT_REACHED with a reason):\n%s", count($unreached), count($routes), implode("\n", $unreached)));
    }

    #[Test]
    #[DataProvider('roles')]
    public function aGetRouteChangesNothingForThisRole(string $role): void
    {
        [$tenant, $user] = $this->organisation('get' . strtolower(substr($role, 5)), [$role]);
        $targets = $this->targets($tenant);
        $spy = $this->spy();
        $spy->attach();
        $failures = [];
        $called = 0;
        foreach ($targets->appRoutes() as $name => $target) {
            $methods = $target['route']->getMethods();
            if (($methods !== [] && !in_array('GET', $methods, true)) || isset(self::NOT_CALLED[$name]) || isset(self::GET_WRITES[$role . ' ' . $name])) {
                continue;
            }
            $url = $targets->url($name, $target);
            if ($url['url'] === null) {
                continue;
            }
            [$status, $written] = $this->call($user, 'GET', (string) $url['url'], $spy, $target);
            ++$called;
            if ($written !== [] && !$this->reviewedGetWrite($targets, $name)) {
                $failures[] = sprintf('%s GET %s (%s) → %d wrote: %s', $role, $url['url'], $name, $status, implode(', ', $written));
            }
            if (!$this->em()->isOpen()) {
                break;
            }
        }
        $spy->detach();

        self::assertGreaterThan(500, $called, 'GET route discovery broke');
        self::assertSame([], $failures, "GET routes that change data as {$role} (move the write to a POST with a token, or mark the action `@get-write-ok: <reason>`):\n" . implode("\n", $failures));
    }

    #[Test]
    #[DataProvider('roles')]
    public function aRoleBelowTheRequirementIsRefused(string $role): void
    {
        [$tenant, $user] = $this->organisation('deny' . strtolower(substr($role, 5)), [$role]);
        $failures = $this->refusalSweep($tenant, $user, $role, false);

        self::assertSame([], $failures, "Routes that serve {$role} although the route asks for more (a missing #[IsGranted], a wrong voter):\n" . implode("\n", $failures));
    }

    #[Test]
    #[DataProvider('reviewers')]
    public function aReviewerRoleWritesNothing(string $role): void
    {
        [$tenant, $user] = $this->organisation('rev' . strtolower(substr($role, 5)), [$role]);
        $failures = $this->refusalSweep($tenant, $user, $role, true);

        self::assertSame([], $failures, "Write routes that serve {$role} although ReadOnlyRoleSubscriber restricts them (reviewer roles are read-only):\n" . implode("\n", $failures));
    }

    #[Test]
    public function aForeignRecordIsUntouched(): void
    {
        [$tenantA, $adminA] = $this->organisation('forea', ['ROLE_ADMIN']);
        $marker = 'foreignmark' . bin2hex(random_bytes(4));
        [$tenantB] = $this->organisation('foreb', ['ROLE_ADMIN']);
        $targets = new RouteTargets(static::getContainer()->get(RouterInterface::class), $this->em(), $tenantB, null, $marker);
        $spy = $this->spy();

        $calls = [];
        foreach ($targets->appRoutes() as $name => $target) {
            $url = $targets->url($name, $target);
            if ($url['url'] === null || !$url['owned'] || isset(self::NOT_CALLED[$name])) {
                continue;
            }
            $methods = $target['route']->getMethods();
            foreach ($methods === [] ? ['GET'] : $methods as $verb) {
                if (in_array($verb, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $calls[] = [$name, $verb, (string) $url['url']];
                }
            }
        }

        WriteSpy::disableCsrfAttribute(static::getContainer());
        $spy->attach();
        $failures = [];
        foreach ($calls as [$name, $verb, $url]) {
            [$status, $written, $body] = $this->call($adminA, $verb, $url, $spy, $targets->appRoutes()[$name]);
            if ($written !== []) {
                $failures[] = sprintf('%s %s (%s) → %d wrote: %s', $verb, $url, $name, $status, implode(', ', $written));
            } elseif ($verb === 'GET' && $status < 400 && str_contains($body, $marker)) {
                $failures[] = sprintf('GET %s (%s) → %d shows a record of another organisation', $url, $name, $status);
            }
            if (!$this->em()->isOpen()) {
                break;
            }
        }
        $spy->detach();

        // A known route must still fail (the fix removes its line here), and must not hide a second finding.
        $stale = [];
        foreach (self::FOREIGN_KNOWN as $route => $reason) {
            $hit = array_filter($failures, static fn (string $f): bool => str_contains($f, '(' . $route . ')'));
            if ($hit === []) {
                $stale[] = $route . ' no longer writes: remove it from FOREIGN_KNOWN';
            }
            $failures = array_values(array_diff($failures, $hit));
        }
        self::assertSame([], $stale);
        self::assertGreaterThan(300, count($calls), 'foreign record discovery broke');
        self::assertSame([], $failures, "Routes that read or write a record of another organisation (tenant A: {$tenantA->getCode()}):\n" . implode("\n", $failures));
    }

    /**
     * @return list<string>
     */
    private function refusalSweep(Tenant $tenant, User $user, string $role, bool $reviewerOnly): array
    {
        $targets = $this->targets($tenant);
        $hierarchy = static::getContainer()->get(RoleHierarchyInterface::class);
        $reachable = $hierarchy->getReachableRoleNames([$role]);
        $subscriber = static::getContainer()->get(ReadOnlyRoleSubscriber::class);

        $calls = [];
        foreach ($targets->appRoutes() as $name => $target) {
            if (isset(self::NOT_CALLED[$name])) {
                continue;
            }
            $required = $this->requiredRoles($target);
            $missing = array_values(array_diff($required, $reachable));
            $verbs = $target['route']->getMethods() ?: ['GET'];
            foreach ($verbs as $verb) {
                if (!in_array($verb, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    continue;
                }
                $isWrite = $verb !== 'GET';
                $reviewerRefused = $isWrite
                    && (in_array('ROLE_AUDITOR', $reachable, true) && !in_array('ROLE_MANAGER', $reachable, true))
                    && $subscriber->isRestricted($name, $verb)
                    && !$this->builtForReviewers($target);
                $expected = $reviewerOnly ? $reviewerRefused : ($missing !== [] || $reviewerRefused);
                if (!$expected) {
                    continue;
                }
                $url = $targets->url($name, $target);
                if ($url['url'] !== null) {
                    $calls[] = [$name, $verb, (string) $url['url'], $missing !== [] ? 'needs ' . implode('+', $missing) : 'reviewers are read-only'];
                }
            }
        }

        WriteSpy::disableCsrfAttribute(static::getContainer());
        $spy = $this->spy();
        $spy->attach();
        $failures = [];
        foreach ($calls as [$name, $verb, $url, $why]) {
            [$status, $written] = $this->call($user, $verb, $url, $spy, $targets->appRoutes()[$name]);
            if ($written !== [] || ($status >= 200 && $status < 300)) {
                $failures[] = sprintf('%s %s (%s, %s) → %d%s', $verb, $url, $name, $why, $status, $written === [] ? '' : ' wrote: ' . implode(', ', $written));
            }
            if (!$this->em()->isOpen()) {
                break;
            }
        }
        $spy->detach();
        self::assertGreaterThanOrEqual(self::MIN_REFUSALS[$role], count($calls), "the sweep found too few routes to refuse for {$role}: expectation discovery broke");

        return $failures;
    }

    /**
     * The roles a route asks for: string `#[IsGranted('ROLE_…')]` on the class and the action (all must hold), the
     * `^/(de|en)/admin` access_control rule, and the lifecycle prefix. Voter attributes and expressions name no role
     * and are not read: the foreign-record sweep and the contract tests cover those.
     *
     * @param array{route: \Symfony\Component\Routing\Route, class: class-string, method: string} $target
     * @return list<string>
     */
    private function requiredRoles(array $target): array
    {
        $required = [];
        $class = new \ReflectionClass($target['class']);
        foreach ([...$class->getAttributes(IsGranted::class), ...$class->getMethod($target['method'])->getAttributes(IsGranted::class)] as $attribute) {
            $granted = $attribute->newInstance();
            // A `ROLE_…` the hierarchy does not know (PermissionVoter's ROLE_VIEW) is a voter attribute, not a role.
            if (is_string($granted->attribute) && $granted->subject === null && in_array($granted->attribute, $this->knownRoles(), true)) {
                $required[] = $granted->attribute;
            }
        }
        $path = $target['route']->getPath();
        if (preg_match('#^/\{_locale\}/admin(/|$)#', $path) === 1 && !str_starts_with($path, '/{_locale}/admin/jobs/')) {
            $required[] = 'ROLE_ADMIN';
        }

        return array_values(array_unique($required));
    }

    /** @return list<string> the roles of security.yaml's role_hierarchy (keys and what they inherit) */
    private function knownRoles(): array
    {
        static $known = null;
        if ($known === null) {
            $hierarchy = static::getContainer()->getParameter('security.role_hierarchy.roles');
            $known = array_values(array_unique(['ROLE_USER', ...array_keys($hierarchy), ...array_merge(...array_values($hierarchy))]));
        }

        return $known;
    }

    /** @param array{route: \Symfony\Component\Routing\Route, class: class-string, method: string} $target */
    private function builtForReviewers(array $target): bool
    {
        $class = new \ReflectionClass($target['class']);
        foreach ([...$class->getAttributes(IsGranted::class), ...$class->getMethod($target['method'])->getAttributes(IsGranted::class)] as $attribute) {
            $granted = $attribute->newInstance();
            if (is_string($granted->attribute) && in_array($granted->attribute, self::REVIEWER_ATTRIBUTES, true)) {
                return true;
            }
            if ($granted->attribute instanceof Expression && str_contains((string) $granted->attribute, \App\Security\Voter\RecordResponsibleVoter::RESPONSIBLE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One call in its own (rolled back) transaction as the given user.
     *
     * @return array{int, list<string>, string} status, writes, body
     */
    /** @param array{route: \Symfony\Component\Routing\Route, class: class-string, method: string} $target */
    private function call(User $user, string $verb, string $url, WriteSpy $spy, array $target): array
    {
        $this->client->loginUser($this->em()->find(User::class, $user->getId()) ?? $user);
        $connection = $this->em()->getConnection();
        $connection->beginTransaction();
        $spy->reset();
        $status = 0;
        $body = '';
        try {
            $parameters = $verb === 'GET' ? [] : RouteBody::for($target);
            $this->client->request($verb, $url, $parameters, [], ['HTTP_ACCEPT' => 'text/html']);
            $status = $this->client->getResponse()->getStatusCode();
            $body = (string) $this->client->getResponse()->getContent();
        } catch (\Throwable $e) {
            $body = $e->getMessage();
        }
        $written = $spy->writes($verb);
        try {
            $connection->rollBack();
        } catch (\Throwable) {
            // the route ended the transaction itself
        }
        if ($this->em()->isOpen()) {
            $this->em()->clear();
        }

        return [$status, $written, $body];
    }

    /** The action carries Gate 65's marker `@get-write-ok: <reason>` in its lead. */
    private function reviewedGetWrite(RouteTargets $targets, string $name): bool
    {
        $target = $targets->appRoutes()[$name] ?? null;
        if ($target === null) {
            return false;
        }
        $method = new \ReflectionMethod($target['class'], $target['method']);
        $lines = file((string) $method->getFileName()) ?: [];
        $lead = '';
        for ($i = $method->getStartLine() - 2; $i >= 0; --$i) {
            $line = trim($lines[$i]);
            if ($line === '}' || str_ends_with($line, '{') || $line === '') {
                break;
            }
            $lead = $line . "\n" . $lead;
        }

        return preg_match('/@get-write-ok:[ \t]*[^\s*\/]/', $lead . $lines[$method->getStartLine() - 1]) === 1;
    }

    private function spy(): WriteSpy
    {
        return new WriteSpy($this->em(), static::getContainer()->get('doctrine.debug_data_holder'));
    }

    private function targets(Tenant $tenant): RouteTargets
    {
        return new RouteTargets(static::getContainer()->get(RouterInterface::class), $this->em(), $tenant, $this->actor ?? null);
    }

    private ?User $actor = null;

    /**
     * @param list<string> $roles
     * @return array{Tenant, User}
     */
    private function organisation(string $prefix, array $roles): array
    {
        $em = $this->em();
        $id = bin2hex(random_bytes(5));
        $tenant = (new Tenant())->setName('Sweep ' . $prefix . ' ' . $id)->setCode($prefix . '_' . $id);
        $modules = static::getContainer()->get(ModuleConfigurationService::class);
        $tenant->setActiveModules(array_values($modules->resolveModuleDependencies(array_keys($modules->getAllModules()))['modules']));
        $em->persist($tenant);
        $user = (new User())
            ->setEmail($prefix . '-' . $id . '@example.test')
            ->setFirstName('Rolf')
            ->setLastName('Sweep')
            ->setRoles($roles)
            ->setPassword('hashed')
            ->setTenant($tenant)
            ->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $this->actor = $user;

        return [$tenant, $user];
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
