<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** #1657: the start page offers the assessment cards only to people who may open them. */
final class WelcomeWizardCardsTest extends WebTestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function roles(): iterable
    {
        yield 'plain user gets no wizard cards' => ['ROLE_USER', false];
        yield 'auditor sees them' => ['ROLE_AUDITOR', true];
    }

    #[Test]
    #[DataProvider('roles')]
    public function wizardCardsFollowTheRouteRule(string $role, bool $expected): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $modules = $this->createStub(ModuleConfigurationService::class);
        $modules->method('isModuleActive')->willReturn(true);
        $modules->method('isModuleActiveForTenant')->willReturn(true);
        $modules->method('getActiveModules')->willReturn(array_keys(\Symfony\Component\Yaml\Yaml::parseFile(dirname(__DIR__, 2) . '/config/modules.yaml')['modules'] ?? []));
        static::getContainer()->set(ModuleConfigurationService::class, $modules);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = uniqid('wc_', true);
        $tenant = (new Tenant())->setName('Welcome ' . $id)->setCode('wc_' . substr($id, -10));
        $em->persist($tenant);
        $user = (new User())->setEmail($id . '@example.test')->setFirstName('W')->setLastName('C')->setRoles([$role])
            ->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);
        $client->request('GET', '/en/welcome');
        self::assertResponseIsSuccessful();
        $links = $client->getCrawler()->filter('#compliance-wizards a[href*="/assess"]')->count();
        if ($expected) {
            self::assertGreaterThan(0, $links, 'the auditor is offered the assessments');
        } else {
            self::assertSame(0, $links, 'a card that leads to a refused page is not offered (#1657)');
        }
    }
}
