<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Einzelne Richtlinie erzeugen": one POST from the wizard page yields a draft of the
 * policy, built from recorded data — the first of the three actions to an approvable
 * policy (then "Zur Prüfung", "Freigeben" on the document page).
 */
final class PolicyTopicControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    /** @var list<User> */
    private array $users = [];
    private ?\App\Entity\PolicyTemplate $createdTemplate = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        try {
            $this->em = $container->get(EntityManagerInterface::class);
            $this->em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Database not available: ' . $e->getMessage());
        }
        $lockFile = $container->getParameter('kernel.project_dir') . '/config/setup_complete.lock';
        if (!file_exists($lockFile)) {
            @file_put_contents($lockFile, date('c'));
        }

        $id = uniqid('ptc_', true);
        $this->tenant = (new Tenant())->setName('Topic ' . $id)->setCode('ptc_' . substr(md5($id), 0, 12));
        $this->tenant->setLegalName('Muster Maschinenbau GmbH');
        $this->em->persist($this->tenant);
        $this->em->flush();
        $this->createdTemplate = \App\Tests\Support\IsoAccessPolicyTemplate::ensure($this->em);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->isOpen()) {
            try {
                $tenant = $this->em->find(Tenant::class, $this->tenant->getId());
                foreach ($this->em->getRepository(Document::class)->findBy(['tenant' => $tenant]) as $doc) {
                    $this->em->remove($doc);
                }
                foreach ($this->em->getRepository(WizardRun::class)->findBy(['tenant' => $tenant]) as $run) {
                    $this->em->remove($run);
                }
                foreach ($this->users as $user) {
                    $managed = $this->em->find(User::class, $user->getId());
                    if ($managed !== null) {
                        $this->em->remove($managed);
                    }
                }
                if ($tenant !== null) {
                    $this->em->remove($tenant);
                }
                $this->em->flush();

            } catch (\Throwable) {
                // other tests' cleanup tolerates leftovers the same way
            }
        }
        if (isset($this->em)) {
            \App\Tests\Support\IsoAccessPolicyTemplate::remove($this->em, $this->createdTemplate);
        }
        parent::tearDown();
    }

    #[Test]
    public function oneActionYieldsADraftFromRecordedData(): void
    {
        $this->client->loginUser($this->user(['ROLE_USER', 'ROLE_CISO']));
        $this->client->request('GET', '/de/policy-wizard');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action$="/policy-wizard/topic"] select[name="topic"]');

        $this->client->request('POST', '/de/policy-wizard/topic', [
            '_token' => $this->csrf('policy_wizard_topic'),
            'topic' => 'access_control',
        ]);

        self::assertResponseRedirects();
        self::assertMatchesRegularExpression('#/de/document/\d+$#', (string) $this->client->getResponse()->headers->get('Location'));
        $this->em->clear();
        $docs = $this->em->getRepository(Document::class)->findBy(['tenant' => $this->em->find(Tenant::class, $this->tenant->getId())]);
        self::assertCount(1, $docs); // only the picked topic, no privacy cross-reference host
        $body = (string) $docs[0]->getPolicyBody();
        self::assertSame('draft', $docs[0]->getStatus());
        self::assertStringContainsString('Muster Maschinenbau GmbH', $body);
        self::assertStringContainsString('alle 3 Monate', $body); // privileged review from the duty calendar
        self::assertStringContainsString('## Festgelegte Werte', $body);
        self::assertStringNotContainsString('[zu ergänzen', $body);
    }

    #[Test]
    public function theTextIsReadableOverRestAndThusMcp(): void
    {
        $ids = static::getContainer()->get(\App\Service\PolicyWizard\SingleTopicPolicyRun::class)
            ->generate($this->tenant, $this->user(['ROLE_USER', 'ROLE_CISO']), 'access_control');
        $this->client->loginUser($this->user(['ROLE_USER']));

        $this->client->request('GET', '/api/documents/' . $ids[0], server: ['HTTP_ACCEPT' => 'application/ld+json']);
        self::assertResponseIsSuccessful();
        $item = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertStringContainsString('## Festgelegte Werte', (string) ($item['policyBody'] ?? ''));

        $this->client->request('GET', '/api/documents', server: ['HTTP_ACCEPT' => 'application/ld+json']);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('policyBody', (string) $this->client->getResponse()->getContent(), 'lists stay metadata');
    }

    #[Test]
    public function anUnknownTopicGeneratesNothing(): void
    {
        $this->client->loginUser($this->user(['ROLE_USER', 'ROLE_CISO']));
        $this->client->request('POST', '/de/policy-wizard/topic', [
            '_token' => $this->csrf('policy_wizard_topic'),
            'topic' => 'no_such_topic',
        ]);

        self::assertResponseRedirects('/de/policy-wizard');
        self::assertSame([], $this->em->getRepository(WizardRun::class)->findBy(['tenant' => $this->tenant]));
    }

    #[Test]
    public function aPlainUserMayNotGenerate(): void
    {
        $this->client->loginUser($this->user(['ROLE_USER']));
        $this->client->request('POST', '/de/policy-wizard/topic', [
            '_token' => $this->csrf('policy_wizard_topic'),
            'topic' => 'access_control',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function theReportChannelIsSavedAsOneBoundedLineWithoutTemplateBraces(): void
    {
        $this->client->loginUser($this->user(['ROLE_USER', 'ROLE_CISO']));
        $this->client->request('POST', '/de/policy-profile/save', [
            '_token' => $this->csrf('policy_profile_save'),
            'param' => ['security_event_report_channel' => "  {{ x }}\n security@example.org " . str_repeat('a', 300)],
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $profile = static::getContainer()->get(\App\Repository\OrganizationSecurityProfileRepository::class)
            ->findForTenant((int) $this->tenant->getId());
        $value = (string) $profile?->getValue('security_event_report_channel');
        self::assertStringStartsWith('x security@example.org', $value);
        self::assertStringNotContainsString('{', $value);
        self::assertStringNotContainsString("\n", $value);
        self::assertSame(200, mb_strlen($value));
        // the repository row belongs to the test tenant: removed with it below
        $managed = $profile !== null ? $this->em->find(\App\Entity\OrganizationSecurityProfile::class, $profile->getId()) : null;
        if ($managed !== null) {
            $this->em->remove($managed);
            $this->em->flush();
        }
    }

    /** @param list<string> $roles */
    private function user(array $roles): User
    {
        $user = new User();
        $user->setEmail(uniqid('ptc_', true) . '@example.test');
        $user->setFirstName('Clara');
        $user->setLastName('Ciso');
        $user->setRoles($roles);
        $user->setPassword('x');
        $user->setTenant($this->tenant);
        $user->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->users[] = $user;

        return $user;
    }

    private function csrf(string $tokenId): string
    {
        $this->client->request('GET', '/de/dashboard');
        $session = $this->client->getRequest()->getSession();
        $token = (new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/' . $tokenId, $token);
        $session->save();

        return $token;
    }
}
