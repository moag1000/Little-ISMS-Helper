<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence\Entra;

use App\Entity\Tenant;
use App\Service\Evidence\Entra\ConditionalAccessCounts;
use App\Service\Evidence\Entra\EntraFetchException;
use App\Service\Evidence\Entra\EntraSettings;
use App\Service\Evidence\Entra\GraphClient;
use App\Service\Evidence\Entra\PrivilegedRoleCounts;
use App\Service\Sso\SsoSecretEncryption;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Policy and role statements against replayed shapes from Microsoft's documentation (read 2026-12-26). */
final class EnforcementCountsTest extends TestCase
{
    private static function policy(string $state, array $users, array $apps, array $controls): array
    {
        return ['state' => $state, 'conditions' => ['users' => $users, 'applications' => $apps], 'grantControls' => ['builtInControls' => $controls]];
    }

    private static function broad(array $over = []): array
    {
        return array_replace_recursive(self::policy('enabled', ['includeUsers' => ['All']], ['includeApplications' => ['All']], ['mfa']) + ['grantControls' => ['operator' => 'OR']], $over);
    }

    #[Test]
    public function onlyAnEnabledUnrestrictedPolicyForAllUsersAndApplicationsDemandingMfaCounts(): void
    {
        $counts = ConditionalAccessCounts::fromPages([[
            self::broad(['conditions' => ['users' => ['excludeUsers' => ['emergency']]]]),
            self::broad(),
            self::broad(['state' => 'enabledForReportingButNotEnforced']),
            self::broad(['state' => 'disabled']),
            self::broad(['conditions' => ['users' => ['includeUsers' => ['one-user']]]]),
            self::broad(['conditions' => ['applications' => ['includeApplications' => ['some-app']]]]),
            self::broad(['grantControls' => ['builtInControls' => ['block']]]),
        ]]);

        self::assertSame([5, 2, 1, 0, 1, 0], [$counts->enabled, $counts->broadMfa, $counts->broadMfaWithExclusions, $counts->narrowedMfa, $counts->reportOnly, $counts->unrecognised]);
        self::assertSame('ok', $counts->result());
    }

    #[Test]
    public function mfaNextToAnotherControlWithOrIsNotMfaButWithAndItIs(): void
    {
        $or = self::broad(['grantControls' => ['builtInControls' => ['mfa', 'compliantDevice'], 'operator' => 'OR']]);
        $and = self::broad(['grantControls' => ['builtInControls' => ['mfa', 'compliantDevice'], 'operator' => 'AND']]);

        self::assertSame(0, ConditionalAccessCounts::fromPages([[$or]])->broadMfa);
        self::assertSame(1, ConditionalAccessCounts::fromPages([[$and]])->broadMfa);
    }

    #[Test]
    public function aPolicyNarrowedByRiskLocationPlatformOrDeviceIsNotBroad(): void
    {
        foreach ([['signInRiskLevels' => ['high']], ['locations' => ['includeLocations' => ['All'], 'excludeLocations' => ['AllTrusted']]], ['platforms' => ['includePlatforms' => ['android']]], ['clientAppTypes' => ['browser']]] as $narrow) {
            $counts = ConditionalAccessCounts::fromPages([[self::broad(['conditions' => $narrow])]]);
            self::assertSame([0, 1], [$counts->broadMfa, $counts->narrowedMfa], json_encode($narrow));
        }
        $emptyShells = ConditionalAccessCounts::fromPages([[self::broad(['conditions' => ['signInRiskLevels' => ['none'], 'platforms' => null, 'locations' => ['@odata.type' => 'x'], 'clientAppTypes' => ['all']]])]]);
        self::assertSame(1, $emptyShells->broadMfa);
    }

    #[Test]
    public function anAuthenticationStrengthIsCountedApartAndNeverJudged(): void
    {
        $counts = ConditionalAccessCounts::fromPages([[self::broad(['grantControls' => ['builtInControls' => [], 'authenticationStrength' => ['id' => '00000000-0000-0000-0000-000000000002']]])]]);

        self::assertSame([0, 1], [$counts->broadMfa, $counts->authenticationStrength]);
        self::assertSame('info', $counts->result());
    }

    #[Test]
    public function aNewOrUnknownStateIsCountedAsUnrecognisedNeverAsEnforcing(): void
    {
        $counts = ConditionalAccessCounts::fromPages([[self::broad(['state' => 'someFutureState']), ['conditions' => 'garbage'], self::broad(['grantControls' => ['builtInControls' => ['unknownFutureValue']]])]]);

        self::assertSame([0, 2], [$counts->broadMfa, $counts->unrecognised]);
        self::assertSame('info', $counts->result());
    }

    #[Test]
    public function securityDefaultsOnAreOkEvenWithoutAPolicyAndUnknownIsNotOff(): void
    {
        self::assertSame('ok', ConditionalAccessCounts::fromPages([[]], true)->result());
        self::assertSame('info', ConditionalAccessCounts::fromPages([[]], false)->result());
        self::assertSame('info', ConditionalAccessCounts::fromPages([[]], null)->result());
    }

    #[Test]
    public function aThrottledRequestIsRetriedAfterRetryAfterAndGivesUpLoudly(): void
    {
        [$tenant, $settings] = $this->tenant();
        $calls = 0;
        $client = new GraphClient(new MockHttpClient(function () use (&$calls): MockResponse {
            ++$calls;

            return match (true) {
                $calls === 1 => new MockResponse('{"access_token":"tok"}'),
                $calls <= 3 => new MockResponse('{}', ['http_code' => 429, 'response_headers' => ['Retry-After: 0']]),
                default => new MockResponse('{"isEnabled":true}'),
            };
        }), $settings);

        self::assertTrue($client->object($tenant, GraphClient::SECURITY_DEFAULTS_URL)['isEnabled']);
        self::assertSame(4, $calls);

        $always = new GraphClient(new MockHttpClient(static fn (string $m, string $u): MockResponse => str_contains($u, 'oauth2')
            ? new MockResponse('{"access_token":"tok"}')
            : new MockResponse('{"error":{"code":"TooManyRequests"}}', ['http_code' => 429, 'response_headers' => ['Retry-After: 0']])), $settings);
        $this->expectException(EntraFetchException::class);
        $this->expectExceptionMessage('graph: HTTP 429 TooManyRequests');
        $always->object($tenant, GraphClient::SECURITY_DEFAULTS_URL);
    }

    private function tenant(): array
    {
        $settings = new EntraSettings(new SsoSecretEncryption('test-secret'), $this->createStub(EntityManagerInterface::class));
        $tenant = new Tenant();
        $settings->save($tenant, true, '11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'x', false, 'A');

        return [$tenant, $settings];
    }

    #[Test]
    public function globalAdministratorsAreCountedAsDistinctPrincipalsWithoutKeepingIds(): void
    {
        $role = PrivilegedRoleCounts::GLOBAL_ADMIN_ROLE_ID;
        $counts = PrivilegedRoleCounts::fromPages([
            [['principalId' => 'a', 'roleDefinitionId' => $role], ['principalId' => 'b', 'roleDefinitionId' => $role]],
            [['principalId' => 'a', 'roleDefinitionId' => $role], ['principalId' => 'c', 'roleDefinitionId' => 'other-role']],
        ]);

        self::assertSame(2, $counts->globalAdmins);
        self::assertSame('info', $counts->result());
        self::assertStringNotContainsString('principalId', serialize($counts));
        self::assertStringContainsString('62e90394-69f5-4237-9190-012177145e10', PrivilegedRoleCounts::URL);
    }

    #[Test]
    public function onlyTheFixedEndpointsCanBeRequested(): void
    {
        [$tenant, $settings] = $this->tenant();
        $client = new GraphClient(new MockHttpClient(static fn (): MockResponse => throw new \LogicException('no request expected')), $settings);

        $this->expectException(EntraFetchException::class);
        $this->expectExceptionMessage('endpoint not allowed');
        iterator_to_array($client->pages($tenant, GraphClient::BASE_URL . 'users'));
    }
}
