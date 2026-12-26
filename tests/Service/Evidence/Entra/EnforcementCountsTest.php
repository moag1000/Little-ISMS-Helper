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

    #[Test]
    public function onlyAnEnabledPolicyForAllUsersAndAllApplicationsRequiringMfaCounts(): void
    {
        $all = ['includeUsers' => ['All']];
        $counts = ConditionalAccessCounts::fromPages([[
            self::policy('enabled', $all + ['excludeUsers' => ['emergency']], ['includeApplications' => ['All']], ['mfa']),
            self::policy('enabled', $all, ['includeApplications' => ['All']], ['mfa', 'compliantDevice']),
            self::policy('enabledForReportingButNotEnforced', $all, ['includeApplications' => ['All']], ['mfa']),
            self::policy('disabled', $all, ['includeApplications' => ['All']], ['mfa']),
            self::policy('enabled', ['includeUsers' => ['one-user']], ['includeApplications' => ['All']], ['mfa']),
            self::policy('enabled', $all, ['includeApplications' => ['some-app']], ['mfa']),
            self::policy('enabled', $all, ['includeApplications' => ['All']], ['block']),
        ]]);

        self::assertSame([5, 2, 1], [$counts->enabled, $counts->requireMfaForAll, $counts->requireMfaForAllWithExclusions]);
        self::assertSame('ok', $counts->result());
    }

    #[Test]
    public function noMatchingPolicyIsOnlyAHintBecauseOtherRoutesExist(): void
    {
        self::assertSame('info', ConditionalAccessCounts::fromPages([[]])->result());
        self::assertSame('info', ConditionalAccessCounts::fromPages([[self::policy('enabled', ['includeUsers' => ['All']], ['includeApplications' => ['All']], ['block'])]])->result());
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
        $settings = new EntraSettings(new SsoSecretEncryption('test-secret'), $this->createStub(EntityManagerInterface::class));
        $tenant = new Tenant();
        $settings->save($tenant, true, '11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'x', false, 'A', '', '');
        $client = new GraphClient(new MockHttpClient(static fn (): MockResponse => throw new \LogicException('no request expected')), $settings);

        $this->expectException(EntraFetchException::class);
        $this->expectExceptionMessage('endpoint not allowed');
        iterator_to_array($client->pages($tenant, GraphClient::BASE_URL . 'users'));
    }
}
