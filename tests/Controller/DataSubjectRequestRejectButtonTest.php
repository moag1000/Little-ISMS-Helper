<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DataSubjectRequest;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** #1698: a request that was only received offered "reject", and the refusal came back in English. */
final class DataSubjectRequestRejectButtonTest extends WebTestCase
{
    #[Test]
    public function rejectIsOfferedOnlyWhereTheWorkflowAllowsIt(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('dr', true));
        $tenant = (new Tenant())->setName('D ' . $uid)->setCode('d_' . $uid);
        $tenant->setActiveModules([...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'privacy']);
        $em->persist($tenant);
        $user = (new User())->setEmail('dr_' . $uid . '@example.com')->setFirstName('D')->setLastName('R')
            ->setRoles(['ROLE_MANAGER', 'ROLE_DPO'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $dsr = (new DataSubjectRequest())->setTenant($tenant)->setRequestType('access')->setDataSubjectName('Person A')
            ->setDescription('x')->setReceivedAt(new \DateTimeImmutable())->setDeadlineAt(new \DateTimeImmutable('+30 days'));
        $em->persist($dsr);
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/de/data-subject-request/' . $dsr->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[action$="/reject"]'), 'reject offered for a received request');

        $dsr->setStatus('in_progress');
        $em->flush();
        $crawler = $client->request('GET', '/de/data-subject-request/' . $dsr->getId());
        self::assertCount(1, $crawler->filter('form[action$="/reject"]'), 'reject missing where the workflow allows it');
    }
}
