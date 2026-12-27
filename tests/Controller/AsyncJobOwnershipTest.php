<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;

/**
 * End-to-end: a risk export dispatched by one user can be polled and
 * downloaded by that user only — not by a colleague who learns the job id.
 */
final class AsyncJobOwnershipTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $cleanup = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $entity) {
            $managed = $this->em->find($entity::class, $entity->getId());
            if ($managed !== null) {
                $this->em->remove($managed);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    #[Test]
    public function onlyTheDispatchingUserCanPollAndDownloadTheExport(): void
    {
        $tenant = new Tenant();
        $tenant->setName('Job Owner Tenant');
        $tenant->setCode('job_owner_' . uniqid());
        $this->em->persist($tenant);
        $owner = $this->user($tenant, 'owner');
        $colleague = $this->user($tenant, 'colleague');
        $this->em->flush();
        $this->cleanup = [$tenant, $owner, $colleague];

        $this->client->loginUser($owner);
        $this->client->request('POST', '/en/risk/export/dispatch', ['_token' => $this->seedCsrf('risk_export_dispatch')]);
        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#/admin/jobs/([0-9a-f-]{36})/progress#', $location);
        preg_match('#/admin/jobs/([0-9a-f-]{36})/progress#', $location, $m);
        $jobId = $m[1];

        $this->client->request('GET', '/en/admin/jobs/' . $jobId . '/status');
        self::assertResponseIsSuccessful();

        $this->client->loginUser($colleague);
        $this->client->request('GET', '/en/admin/jobs/' . $jobId . '/status');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/en/admin/jobs/' . $jobId . '/progress');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/en/risk/export/download/' . $jobId);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($owner);
        $this->client->request('GET', '/en/risk/export/download/' . $jobId);
        self::assertResponseIsSuccessful();
    }

    /**
     * #1654: a failed job carries the raw exception (class, server paths, stack trace). A person without
     * the administration role reads one plain sentence; the administration keeps the details.
     */
    #[Test]
    public function aFailedJobShowsServerPathsOnlyToTheAdministration(): void
    {
        $tenant = new Tenant();
        $tenant->setName('Job Failure Tenant');
        $tenant->setCode('job_fail_' . uniqid());
        $this->em->persist($tenant);
        $plain = $this->user($tenant, 'plain');
        $admin = $this->user($tenant, 'admin');
        $admin->setRoles(['ROLE_ADMIN']);
        $this->em->flush();
        $this->cleanup = [$tenant, $plain, $admin];

        foreach ([[$plain, false], [$admin, true]] as [$who, $seesDetails]) {
            $this->client->loginUser($who);
            $this->client->request('POST', '/en/risk/export/dispatch', ['_token' => $this->seedCsrf('risk_export_dispatch')]);
            preg_match('#/admin/jobs/([0-9a-f-]{36})/progress#', (string) $this->client->getResponse()->headers->get('Location'), $m);
            static::getContainer()->get(\App\Service\Job\JobStatusService::class)->markFailed(
                $m[1],
                'IoException: Text extraction failed in /var/www/html/src/Service/X.php:60',
                "#0 /var/www/html/src/Service/X.php(60): run()\n#1 {main}",
            );

            $this->client->request('GET', '/en/admin/jobs/' . $m[1] . '/status');
            $json = (string) json_encode(json_decode((string) $this->client->getResponse()->getContent(), true), JSON_UNESCAPED_SLASHES);
            self::assertSame($seesDetails, str_contains($json, '/var/www/html'), $seesDetails ? 'the administration sees the details' : 'no server path for a plain user');
            self::assertSame($seesDetails, str_contains($json, 'IoException'));
        }
    }

    /**
     * #1702: after completion the one button names the next step, not just "Back".
     */
    #[Test]
    public function theProgressPageNamesTheNextStepWhenTheDispatcherGivesOne(): void
    {
        $tenant = new Tenant();
        $tenant->setName('Job Next Tenant');
        $tenant->setCode('job_next_' . uniqid());
        $this->em->persist($tenant);
        $owner = $this->user($tenant, 'next');
        $this->em->flush();
        $this->cleanup = [$tenant, $owner];

        $this->client->loginUser($owner);
        $this->client->request('POST', '/en/risk/export/dispatch', ['_token' => $this->seedCsrf('risk_export_dispatch')]);
        preg_match('#/admin/jobs/([0-9a-f-]{36})/progress#', (string) $this->client->getResponse()->headers->get('Location'), $m);
        $jobs = static::getContainer()->get(\App\Service\Job\JobStatusService::class);

        $this->client->request('GET', '/en/admin/jobs/' . $m[1] . '/progress?return=/en/risk/');
        self::assertSelectorTextContains('[data-async-job-target="backLink"]', 'Back');

        $jobs->updatePayload($m[1], ['_next_label' => 'Next: check fields']);
        $this->client->request('GET', '/en/admin/jobs/' . $m[1] . '/progress?return=/en/risk/');
        self::assertSelectorTextContains('[data-async-job-target="backLink"]', 'Next: check fields');
    }

    private function user(Tenant $tenant, string $marker): User
    {
        $user = new User();
        $user->setEmail('job_' . $marker . '_' . uniqid() . '@example.com');
        $user->setFirstName($marker);
        $user->setLastName('Job');
        $user->setRoles(['ROLE_USER']);
        $user->setPassword('hashed_password');
        $user->setTenant($tenant);
        $user->setIsActive(true);
        $this->em->persist($user);

        return $user;
    }

    private function seedCsrf(string $tokenId): string
    {
        $this->client->request('GET', '/en/risk/');
        $session = $this->client->getRequest()->getSession();
        $token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/' . $tokenId, $token);
        $session->save();

        return $token;
    }
}
