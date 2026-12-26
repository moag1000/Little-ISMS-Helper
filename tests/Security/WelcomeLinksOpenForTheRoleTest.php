<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\Entity\User;
use App\Http\PageAccess;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * #1599: the welcome page links only where the role may go. Every module card and create button on the page
 * is opened as the role that sees it; a refusal means the page offered a door it keeps shut. The overdue-chain
 * row targets an admin page, so a manager must not be offered it.
 */
final class WelcomeLinksOpenForTheRoleTest extends WebTestCase
{
    #[Test]
    public function everyLinkOnTheWelcomePageOpensForTheRoleThatSeesIt(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(5));
        $tenant = (new Tenant())->setName('WLO ' . $id)->setCode('wlo_' . $id);
        $modules = static::getContainer()->get(ModuleConfigurationService::class);
        $tenant->setActiveModules(array_values($modules->resolveModuleDependencies(array_keys($modules->getAllModules()))['modules']));
        $em->persist($tenant);
        $users = [];
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_ADMIN'] as $role) {
            $users[$role] = $this->user($em, $tenant, $role);
        }
        $em->flush();

        $checked = 0;
        foreach ($users as $role => $user) {
            $client->loginUser($user);
            $crawler = $client->request('GET', '/de/welcome');
            self::assertSame(200, $client->getResponse()->getStatusCode(), $role);
            foreach ($crawler->filter('.module-card a[href], #urgent-tasks a[href]')->extract(['href']) as $href) {
                $client->request('GET', $href);
                self::assertNotSame(403, $client->getResponse()->getStatusCode(), sprintf('%s is offered %s on the welcome page and refused there', $role, $href));
                ++$checked;
            }
        }
        self::assertGreaterThan(8, $checked, 'the page offered (almost) no link: the test would be hollow');
    }

    #[Test]
    public function theOverdueChainRowIsOfferedOnlyToWhoMayOpenItsPage(): void
    {
        self::bootKernel();
        $access = static::getContainer()->get(PageAccess::class);
        $storage = static::getContainer()->get('security.token_storage');
        $url = static::getContainer()->get('router')->generate('app_workflow_overdue', ['_locale' => 'de']);

        foreach (['ROLE_MANAGER' => false, 'ROLE_ADMIN' => true] as $role => $expected) {
            $user = (new User())->setRoles([$role]);
            $storage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
            self::assertSame($expected, $access->allows($url), $role);
        }
    }

    private function user(EntityManagerInterface $em, Tenant $tenant, string $role): User
    {
        $user = (new User())
            ->setEmail('wlo-' . bin2hex(random_bytes(4)) . '@example.test')
            ->setFirstName('Welle')
            ->setLastName('Rolle')
            ->setRoles([$role])
            ->setPassword('hashed')
            ->setTenant($tenant)
            ->setIsActive(true);
        $em->persist($user);

        return $user;
    }
}
