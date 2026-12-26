<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\SystemSettingsRepository;
use App\Repository\UserRepository;
use App\Service\BackupService;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * What a new admin still has to set up, read from data that already exists (no stored progress, no new table):
 * a step is listed while its fact is missing and disappears by itself once it is true. Read-only, so safe on GET.
 *
 * One mechanism for the admin start page; the guided tours (GuidedTourService) are not repeated here.
 */
final readonly class AdminSetupChecklist
{
    public function __construct(
        private Security $security,
        private UserRepository $users,
        private ComplianceFrameworkRepository $frameworks,
        private BackupService $backups,
        private SystemSettingsRepository $settings,
    ) {
    }

    /**
     * @return list<array{key: string, route: string}> open steps in the order an admin should take them
     */
    public function openSteps(): array
    {
        $user = $this->security->getUser();
        $tenant = $user instanceof User ? $user->getTenant() : null;
        if ($tenant === null) {
            return [];
        }

        $open = [];
        if ($this->users->countActiveByTenant($tenant) <= 1) {
            $open[] = ['key' => 'users', 'route' => 'user_management_new'];
        }
        // @role-lookup-ok: existence check, no recipient (same question as the "no top management" hint)
        if ($this->users->findByRoleInTenant('ROLE_TOP_MGMT', $tenant) === []) {
            $open[] = ['key' => 'top_management', 'route' => 'user_management_index'];
        }
        if ($this->frameworks->findActiveFrameworks() === []) {
            $open[] = ['key' => 'frameworks', 'route' => 'admin_compliance_index'];
        }
        if ($this->backups->listBackups($tenant) === []) {
            $open[] = ['key' => 'backup', 'route' => 'data_backup_index'];
        }
        // Only the operator can change it; an organisation admin is not asked to do what the page would refuse.
        if ($this->security->isGranted('ADMIN_GLOBAL_OP') && $this->settings->getSetting('security', 'mfa_required_roles', []) === []) {
            $open[] = ['key' => 'mfa', 'route' => 'admin_settings_security'];
        }

        return $open;
    }
}
