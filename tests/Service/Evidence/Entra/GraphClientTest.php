<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence\Entra;

use App\Entity\Tenant;
use App\Service\Evidence\Entra\EntraFetchException;
use App\Service\Evidence\Entra\EntraSettings;
use App\Service\Evidence\Entra\GraphClient;
use App\Service\Evidence\Entra\MfaRegistrationCounts;
use App\Service\Sso\SsoSecretEncryption;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The adapter against a replayed Graph answer (shape taken from Microsoft's documentation of
 * GET /reports/authenticationMethods/userRegistrationDetails, read 2026-12-26). No real directory was available:
 * what stays unproven is Microsoft's live behaviour (licence requirement, page size, throttling), not our handling.
 */
final class GraphClientTest extends TestCase
{
    private const DIR = '11111111-2222-3333-4444-555555555555';
    private const APP = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    private function tenant(bool $enabled = true): array
    {
        $settings = new EntraSettings(new SsoSecretEncryption('test-secret'), $this->createStub(EntityManagerInterface::class));
        $tenant = new Tenant();
        $settings->save($tenant, $enabled, self::DIR, self::APP, 'the-client-secret', false, 'A.5.17');

        return [$tenant, $settings];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function page(array $rows, ?string $next = null): MockResponse
    {
        return new MockResponse(json_encode(['value' => $rows] + ($next !== null ? ['@odata.nextLink' => $next] : []), JSON_THROW_ON_ERROR));
    }

    private static function row(string $type, bool $admin, bool $mfa): array
    {
        return ['id' => 'x', 'userPrincipalName' => 'secret.person@example.test', 'userDisplayName' => 'Secret Person', 'isAdmin' => $admin, 'isMfaRegistered' => $mfa, 'userType' => $type];
    }

    #[Test]
    public function countsMembersAndAdminsAcrossPagesAndKeepsNoNames(): void
    {
        [$tenant, $settings] = $this->tenant();
        $requests = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return match (count($requests)) {
                1 => new MockResponse('{"access_token":"tok"}'),
                2 => self::page([self::row('member', false, true), self::row('guest', false, false), self::row('member', true, true)], 'https://graph.microsoft.com/v1.0/reports/authenticationMethods/userRegistrationDetails?$skiptoken=abc'),
                default => self::page([self::row('member', false, false), self::row('member', true, false)]),
            };
        });

        $counts = MfaRegistrationCounts::fromPages((new GraphClient($http, $settings))->registrationPages($tenant));

        self::assertSame([4, 2, 2, 1], [$counts->members, $counts->membersRegistered, $counts->admins, $counts->adminsRegistered]);
        self::assertSame('deviation', $counts->result());
        self::assertCount(3, $requests);
        self::assertSame('POST', $requests[0][0]);
        self::assertSame('https://login.microsoftonline.com/' . self::DIR . '/oauth2/v2.0/token', $requests[0][1]);
        self::assertStringContainsString('scope=https%3A%2F%2Fgraph.microsoft.com%2F.default', (string) $requests[0][2]['body']);
        self::assertSame(['GET', GraphClient::REPORT_URL], [$requests[1][0], $requests[1][1]]);
        self::assertContains('Authorization: Bearer tok', $requests[1][2]['headers']);
        self::assertStringNotContainsString('secret.person', serialize($counts));
    }

    #[Test]
    public function everyMemberRegisteredIsOkAndNoAccountsIsInfo(): void
    {
        self::assertSame('ok', MfaRegistrationCounts::fromPages([[self::row('member', false, true)]])->result());
        self::assertSame('info', MfaRegistrationCounts::fromPages([[self::row('guest', false, true)]])->result());
    }

    #[Test]
    public function aNextLinkOutsideGraphIsNotFollowed(): void
    {
        [$tenant, $settings] = $this->tenant();
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls): MockResponse {
            return ++$calls === 1 ? new MockResponse('{"access_token":"tok"}') : self::page([self::row('member', false, true)], 'https://evil.example/next');
        });

        MfaRegistrationCounts::fromPages((new GraphClient($http, $settings))->registrationPages($tenant));

        self::assertSame(2, $calls);
    }

    #[Test]
    public function aRefusalNamesMicrosoftsErrorCodeButNeitherSecretNorDescription(): void
    {
        [$tenant, $settings] = $this->tenant();
        $http = new MockHttpClient(new MockResponse('{"error":"invalid_client","error_description":"AADSTS7000215 the-client-secret trace 123"}', ['http_code' => 401]));

        try {
            iterator_to_array((new GraphClient($http, $settings))->registrationPages($tenant));
            self::fail('Expected a failure.');
        } catch (EntraFetchException $e) {
            self::assertSame('token: HTTP 401 invalid_client', $e->getMessage());
        }
    }

    #[Test]
    public function aDeniedReportIsAnErrorNotAnEmptyResult(): void
    {
        [$tenant, $settings] = $this->tenant();
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls): MockResponse {
            return ++$calls === 1 ? new MockResponse('{"access_token":"tok"}') : new MockResponse('{"error":{"code":"Authorization_RequestDenied","message":"x"}}', ['http_code' => 403]);
        });

        $this->expectException(EntraFetchException::class);
        $this->expectExceptionMessage('graph: HTTP 403 Authorization_RequestDenied');
        iterator_to_array((new GraphClient($http, $settings))->registrationPages($tenant));
    }

    #[Test]
    public function theSecretIsStoredEncryptedAndAnEmptyFieldKeepsIt(): void
    {
        [$tenant, $settings] = $this->tenant();
        self::assertStringNotContainsString('the-client-secret', json_encode($tenant->getSettings(), JSON_THROW_ON_ERROR));
        self::assertSame('the-client-secret', $settings->secret($tenant));

        $stored = $settings->save($tenant, true, self::DIR, self::APP, null, false, 'A.5.17');

        self::assertSame('the-client-secret', $settings->secret($tenant));
        self::assertArrayNotHasKey('client_secret', $stored);
        self::assertTrue($settings->isReady($tenant));
    }

    #[Test]
    public function offByDefaultAndNotReadyWithoutEveryCredential(): void
    {
        $settings = new EntraSettings(new SsoSecretEncryption('test-secret'), $this->createStub(EntityManagerInterface::class));
        self::assertFalse($settings->isReady(new Tenant()));
        [$off] = $this->tenant(false);
        self::assertFalse($settings->isReady($off));
    }
}
