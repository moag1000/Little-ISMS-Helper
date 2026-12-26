<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\DataBreach;
use App\Entity\DataSubjectRequest;
use App\Entity\Tenant;
use App\Entity\User;
use App\Security\PersonalDataVisibility;
use App\Service\ModuleConfigurationService;
use App\Tests\Contract\Support\ContractRecordFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1599: a list that shows a person only their own records must not print figures over all of them
 * (totals, scores, overdue counts, averages) — those hand over what the list withholds. Pages are driven
 * as a plain account and as a manager with records the account is not responsible for.
 *
 * Every controller that filters a list through {@see PersonalDataVisibility} must name its pages here.
 */
final class LimitedViewFiguresTest extends WebTestCase
{
    /** A number no other figure on the page can be: the affected persons of the one breach. */
    private const int AFFECTED = 7654321;

    /** Controllers that take PersonalDataVisibility → the pages (path) the test below drives. */
    private const array PAGES = [
        \App\Controller\DataBreachController::class => ['/de/data-breach', '/de/data-breach/dashboard'],
        \App\Controller\DataSubjectRequestController::class => ['/de/data-subject-request'],
        // ConsentController counts only what the list shows (chips follow readable()); no organisation figure.
        \App\Controller\ConsentController::class => [],
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function everyControllerWithALimitedListIsCoveredHere(): void
    {
        $taking = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Controller/{,*/}*Controller.php', GLOB_BRACE) ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'PersonalDataVisibility $')) {
                $class = 'App\\Controller\\' . str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(dirname(__DIR__, 2) . '/src/Controller/')));
                $taking[] = $class;
            }
        }
        sort($taking);
        $named = array_keys(self::PAGES);
        sort($named);
        self::assertSame($taking, $named, 'a controller filters lists through PersonalDataVisibility without a page in PAGES (or the reverse)');
    }

    #[Test]
    public function aPlainAccountSeesNoFigureOverRecordsItCannotRead(): void
    {
        [$tenant, $plain, $manager] = $this->organisation();

        $this->client->loginUser($manager);
        $this->client->request('GET', '/de/data-breach');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString((string) self::AFFECTED, (string) $this->client->getResponse()->getContent(), 'the manager sees the total (the test would be hollow otherwise)');
        $this->client->request('GET', '/de/data-subject-request');
        self::assertStringContainsString($this->overdueTitleText(), (string) $this->client->getResponse()->getContent(), 'the manager sees the overdue alert');

        $this->client->loginUser($plain);
        $this->client->request('GET', '/de/data-breach');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString((string) self::AFFECTED, $content, 'affected persons of breaches the account cannot read');
        self::assertStringNotContainsString('display-1', $content, 'compliance score over every breach');

        $this->client->request('GET', '/de/data-breach/dashboard');
        self::assertTrue($this->client->getResponse()->isRedirect('/de/data-breach'), 'the figures page is for who may read every breach');

        $this->client->request('GET', '/de/data-subject-request');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringNotContainsString($this->overdueTitleText(), (string) $this->client->getResponse()->getContent(), 'overdue alert over every request');
    }

    #[Test]
    public function theWorkflowListPrintsOrganisationTotalsOnlyToManagers(): void
    {
        [, $plain, $manager] = $this->organisation();

        $this->client->loginUser($manager);
        $this->client->request('GET', '/de/workflow');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('data-tour="workflows"', (string) $this->client->getResponse()->getContent(), 'the manager sees the totals (the test would be hollow otherwise)');

        $this->client->loginUser($plain);
        $this->client->request('GET', '/de/workflow');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('data-tour="workflows"', (string) $this->client->getResponse()->getContent(), 'totals over every chain of the organisation');
    }

    private function overdueTitleText(): string
    {
        return static::getContainer()->get('translator')->trans('dsr.alert.overdue_title', [], 'data_subject_request', 'de');
    }

    /** @return array{Tenant, User, User} */
    private function organisation(): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(5));
        $tenant = (new Tenant())->setName('LVF ' . $id)->setCode('lvf_' . $id);
        $modules = static::getContainer()->get(ModuleConfigurationService::class);
        $tenant->setActiveModules(array_values($modules->resolveModuleDependencies(['privacy'])['modules']));
        $em->persist($tenant);
        $em->flush();

        $factory = new ContractRecordFactory($em);
        $breach = $factory->create(DataBreach::class, $tenant, 'lvf');
        $breach->setAffectedDataSubjects(self::AFFECTED);
        $request = $factory->create(DataSubjectRequest::class, $tenant, 'lvf');
        $request->setStatus('received')->setReceivedAt(new \DateTimeImmutable('-90 days'))->setDeadlineAt(new \DateTimeImmutable('-60 days'));

        $users = [];
        foreach (['ROLE_USER', 'ROLE_MANAGER'] as $role) {
            $user = (new User())
                ->setEmail('lvf-' . bin2hex(random_bytes(4)) . '@example.test')
                ->setFirstName('Lena')
                ->setLastName('Limited')
                ->setRoles([$role])
                ->setPassword('hashed')
                ->setTenant($tenant)
                ->setIsActive(true);
            $em->persist($user);
            $users[] = $user;
        }
        $em->flush();

        return [$tenant, $users[0], $users[1]];
    }
}
