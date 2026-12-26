<?php

declare(strict_types=1);

namespace App\Tests\Service\Admin;

use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\SystemSettingsRepository;
use App\Repository\UserRepository;
use App\Service\Admin\AdminSetupChecklist;
use App\Service\BackupService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class AdminSetupChecklistTest extends TestCase
{
    /** @param array<string, mixed> $facts */
    private function checklist(array $facts, bool $operator = true, bool $withTenant = true): AdminSetupChecklist
    {
        $user = $this->createStub(User::class);
        $user->method('getTenant')->willReturn($withTenant ? $this->createStub(Tenant::class) : null);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturn($operator);
        $users = $this->createStub(UserRepository::class);
        $users->method('countActiveByTenant')->willReturn($facts['activeUsers']);
        $users->method('findByRoleInTenant')->willReturn($facts['topManagement']);
        $frameworks = $this->createStub(ComplianceFrameworkRepository::class);
        $frameworks->method('findActiveFrameworks')->willReturn($facts['frameworks']);
        $backups = $this->createStub(BackupService::class);
        $backups->method('listBackups')->willReturn($facts['backups']);
        $settings = $this->createStub(SystemSettingsRepository::class);
        $settings->method('getSetting')->willReturn($facts['mfaRoles']);

        return new AdminSetupChecklist($security, $users, $frameworks, $backups, $settings);
    }

    /** @return array<string, mixed> */
    private static function everythingDone(): array
    {
        return ['activeUsers' => 5, 'topManagement' => [new \stdClass()], 'frameworks' => [new \stdClass()], 'backups' => [['filename' => 'b']], 'mfaRoles' => ['ROLE_ADMIN']];
    }

    #[Test]
    public function aFreshInstallListsEveryStepInOrder(): void
    {
        $steps = $this->checklist(['activeUsers' => 1, 'topManagement' => [], 'frameworks' => [], 'backups' => [], 'mfaRoles' => []])->openSteps();

        self::assertSame(['users', 'top_management', 'frameworks', 'backup', 'mfa'], array_column($steps, 'key'));
    }

    #[Test]
    public function aDoneStepDisappears(): void
    {
        self::assertSame([], $this->checklist(self::everythingDone())->openSteps());

        foreach (['activeUsers' => ['users', 1], 'topManagement' => ['top_management', []], 'frameworks' => ['frameworks', []], 'backups' => ['backup', []], 'mfaRoles' => ['mfa', []]] as $fact => [$key, $missing]) {
            $steps = $this->checklist([$fact => $missing] + self::everythingDone())->openSteps();
            self::assertSame([$key], array_column($steps, 'key'), $fact);
        }
    }

    #[Test]
    public function anOrganisationAdminIsNotAskedForTheOperatorsSetting(): void
    {
        $steps = $this->checklist(['mfaRoles' => []] + self::everythingDone(), operator: false)->openSteps();

        self::assertSame([], $steps);
    }

    #[Test]
    public function withoutAnOrganisationThereIsNothingToAsk(): void
    {
        self::assertSame([], $this->checklist(['activeUsers' => 0, 'topManagement' => [], 'frameworks' => [], 'backups' => [], 'mfaRoles' => []], withTenant: false)->openSteps());
    }
}
