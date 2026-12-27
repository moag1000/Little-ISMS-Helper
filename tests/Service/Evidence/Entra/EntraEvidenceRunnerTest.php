<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence\Entra;

use App\Entity\Control;
use App\Entity\Tenant;
use App\Service\Evidence\Entra\EntraEvidenceRunner;
use App\Service\Evidence\Entra\EntraSettings;
use App\Service\Evidence\Entra\GraphClient;
use App\Repository\SuggestionRepository;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The adapter delivers into the queue like any sender: a pending evidence offer, the control itself untouched. */
final class EntraEvidenceRunnerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private Control $control;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $id = uniqid('en_', true);
        $this->tenant = (new Tenant())->setName('EN ' . $id)->setCode('en_' . str_replace('.', '', $id));
        $this->em->persist($this->tenant);
        $this->control = (new Control())->setTenant($this->tenant)->setControlId('EN-1')->setName('Anmeldung')
            ->setDescription('t')->setCategory('organizational')->setApplicable(true)->setImplementationStatus('planned');
        $this->em->persist($this->control);
        $this->em->flush();
    }

    private function runner(MockHttpClient $http): EntraEvidenceRunner
    {
        $c = static::getContainer();
        $settings = $c->get(EntraSettings::class);

        return new EntraEvidenceRunner(
            $settings,
            new GraphClient($http, $settings),
            $c->get(\App\Repository\ControlRepository::class),
            $c->get(EvidenceOfferKind::class),
            $c->get(\App\Service\Suggestion\SuggestionQueue::class),
            $c->get(\App\Service\Suggestion\SuggestionText::class),
            $c->get(\App\Service\AuditLogger::class),
            $c->get(\App\Service\TenantContext::class),
        );
    }

    private static function http(bool $allRegistered): MockHttpClient
    {
        $calls = 0;

        return new MockHttpClient(function () use (&$calls, $allRegistered): MockResponse {
            return ++$calls === 1
                ? new MockResponse('{"access_token":"tok"}')
                : new MockResponse(json_encode(['value' => [
                    ['isAdmin' => true, 'isMfaRegistered' => true, 'userType' => 'member'],
                    ['isAdmin' => false, 'isMfaRegistered' => $allRegistered, 'userType' => 'member'],
                ]], JSON_THROW_ON_ERROR));
        });
    }

    private function setUpSettings(bool $enabled, string $ca = '', string $roles = ''): void
    {
        static::getContainer()->get(EntraSettings::class)->save($this->tenant, $enabled, '11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'secret', false, 'EN-1', $ca, $roles);
    }

    #[Test]
    public function everyConfiguredStatementIsOfferedForItsOwnControlAndAMissingPermissionStopsOnlyThatOne(): void
    {
        $ca = (new Control())->setTenant($this->tenant)->setControlId('EN-2')->setName('Zugriff')
            ->setDescription('t')->setCategory('organizational')->setApplicable(true)->setImplementationStatus('planned');
        $this->em->persist($ca);
        $this->em->flush();
        $this->setUpSettings(true, 'EN-2');
        $urls = [];
        $http = new MockHttpClient(function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;
            if (str_contains($url, 'oauth2')) {
                return new MockResponse('{"access_token":"tok","expires_in":3599}');
            }
            if (str_contains($url, 'conditionalAccess')) {
                return new MockResponse(json_encode(['value' => [
                    ['state' => 'enabled', 'conditions' => ['users' => ['includeUsers' => ['All'], 'excludeGroups' => ['g']], 'applications' => ['includeApplications' => ['All']]], 'grantControls' => ['builtInControls' => ['mfa']]],
                    ['state' => 'enabledForReportingButNotEnforced', 'conditions' => ['users' => ['includeUsers' => ['All']], 'applications' => ['includeApplications' => ['All']]], 'grantControls' => ['builtInControls' => ['mfa']]],
                ]], JSON_THROW_ON_ERROR));
            }

            return new MockResponse('{"error":{"code":"Authorization_RequestDenied"}}', ['http_code' => 403]);
        });

        $outcome = $this->runner($http)->run($this->tenant);

        self::assertSame('error', $outcome['status']);
        self::assertSame(['mfa' => 'error', 'conditional_access' => 'offered'], $outcome['checks']);
        self::assertStringContainsString('mfa: graph: HTTP 403 Authorization_RequestDenied', (string) $outcome['error']);
        $pending = static::getContainer()->get(SuggestionRepository::class)->findPending($this->tenant, EvidenceOfferKind::KEY);
        self::assertCount(1, $pending);
        self::assertSame('ok', $pending[0]->getPayload()['result']);
        $summary = $pending[0]->getPayload()['summary'];
        self::assertStringContainsString('verlangen 1 die zweite Stufe', $summary);
        self::assertStringContainsString('davon 1 mit Ausnahmen', $summary);
        self::assertStringContainsString('1 nur im Berichtsmodus', $summary);
        self::assertStringContainsString('Sicherheitsstandards: nicht lesbar', $summary, 'a refused read is "unknown", never "off"');
        self::assertContains('https://graph.microsoft.com/v1.0/identity/conditionalAccess/policies', $urls);
    }

    #[Test]
    public function aSwitchedOffAdapterFetchesNothing(): void
    {
        $this->setUpSettings(false);
        $http = new MockHttpClient(static fn (): MockResponse => throw new \LogicException('must not be called'));

        self::assertSame('not_ready', $this->runner($http)->run($this->tenant)['status']);
    }

    #[Test]
    public function theRetrievalBecomesAPendingEvidenceOfferAndChangesNothingElse(): void
    {
        $this->setUpSettings(true);

        $outcome = $this->runner(self::http(false))->run($this->tenant);

        self::assertSame('offered', $outcome['status']);
        $pending = static::getContainer()->get(SuggestionRepository::class)->findPending($this->tenant, EvidenceOfferKind::KEY);
        self::assertCount(1, $pending);
        self::assertSame('deviation', $pending[0]->getPayload()['result']);
        self::assertSame('Microsoft Entra ID, MFA-Registrierung', $pending[0]->getPayload()['source']);
        self::assertSame(Control::class, $pending[0]->getSubjectClass());
        self::assertStringContainsString('1', $pending[0]->getRationale());
        $this->em->refresh($this->control);
        self::assertSame('planned', $this->control->getImplementationStatus());
        self::assertCount(0, $this->control->getEvidenceDocuments());
        self::assertNull(static::getContainer()->get(EntraSettings::class)->get($this->tenant)['last_error']);

        self::assertSame('unchanged', $this->runner(self::http(false))->run($this->tenant)['status'], 'the same statement is not queued twice');
    }

    #[Test]
    public function aFailureIsRecordedAndOffersNothing(): void
    {
        $this->setUpSettings(true);
        $http = new MockHttpClient(new MockResponse('{"error":"invalid_client"}', ['http_code' => 401]));

        self::assertSame('error', $this->runner($http)->run($this->tenant)['status']);
        self::assertSame('mfa: token: HTTP 401 invalid_client', static::getContainer()->get(EntraSettings::class)->get($this->tenant)['last_error']);
        self::assertCount(0, static::getContainer()->get(SuggestionRepository::class)->findPending($this->tenant, EvidenceOfferKind::KEY));
    }
}
