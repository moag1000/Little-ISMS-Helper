<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\TenantPolicySetting;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Entity\OrganizationSecurityProfile;
use App\Repository\OrganizationSecurityProfileRepository;
use App\Repository\PersonRepository;
use App\Repository\RecurringDutyRepository;
use App\Entity\RecurringDuty;
use App\Repository\TenantPolicySettingRepository;
use App\Repository\UserRepository;
use App\Service\PolicyParameter\FrameworkConstraintChecker;
use App\Service\PolicyParameter\FrameworkCoverageEvaluator;
use App\Service\PolicyParameter\PolicyBaselineApplier;
use App\Service\PolicyParameter\PolicyBaselineCatalog;
use App\Service\PolicyParameter\PolicyParameterCatalog;
use App\Service\PolicyParameter\PolicyParameterResolver;
use App\Service\PolicyParameter\PolicyParameterVariables;
use App\Service\PolicyParameter\PolicyProfileManager;
use App\Service\PolicyWizard\VariableCollector;
use App\Service\PolicyWizard\WizardStepKeys;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Policy-Wizard W3 — VariableCollector unit tests.
 *
 * Asserts the §11.2 "do not make the user re-type" promise: tenant
 * data + WizardRun.inputs flow into a flat var bag without leaking
 * raw template markers.
 */
#[AllowMockObjectsWithoutExpectations]
final class VariableCollectorTest extends TestCase
{
    private function makeTenant(int $id = 7, ?string $legalName = 'MyCompany GmbH', ?string $name = 'MyCompany'): Tenant
    {
        $stub = $this->createStub(Tenant::class);
        $stub->method('getId')->willReturn($id);
        $stub->method('getLegalName')->willReturn($legalName);
        $stub->method('getName')->willReturn($name);
        return $stub;
    }

    private function makeUser(
        int $id,
        string $first,
        string $last,
        string $email = 'user@example.com',
        ?Tenant $tenant = null,
    ): User {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);
        $user->method('getTenant')->willReturn($tenant);
        $user->method('getFullName')->willReturn(trim($first . ' ' . $last));
        $user->method('getEmail')->willReturn($email);
        return $user;
    }

    private function makeRun(Tenant $tenant, array $inputs): WizardRun
    {
        $run = new WizardRun();
        $run->setTenant($tenant);
        $run->setMode(WizardStepKeys::MODE_FULL);
        $run->setInputs($inputs);
        return $run;
    }

    private function makePerson(int $id, string $name, ?Tenant $tenant): Person
    {
        $person = $this->createStub(Person::class);
        $person->method('getId')->willReturn($id);
        $person->method('getFullName')->willReturn($name);
        $person->method('getTenant')->willReturn($tenant);
        return $person;
    }

    private function makeCollector(
        ?TenantPolicySettingRepository $settingRepo = null,
        ?UserRepository $userRepo = null,
        ?PersonRepository $personRepo = null,
    ): VariableCollector {
        $settingRepo ??= $this->createStub(TenantPolicySettingRepository::class);
        $userRepo ??= $this->createStub(UserRepository::class);
        return new VariableCollector($settingRepo, $userRepo, personRepository: $personRepo);
    }

    #[Test]
    public function mergesPolicyParameterInterpolationVariables(): void
    {
        $configRoot = \dirname(__DIR__, 3) . '/config';
        $params = new PolicyParameterCatalog($configRoot . '/policy_parameters');
        $baselines = new PolicyBaselineCatalog($configRoot . '/policy_baselines');
        $manager = new PolicyProfileManager(
            $params,
            $baselines,
            new PolicyParameterResolver($params),
            new PolicyBaselineApplier($baselines),
            new FrameworkCoverageEvaluator($params, new FrameworkConstraintChecker()),
        );

        // Profile pre-filled from the finance_bafin baseline -> mfa_scope = all.
        $profile = new OrganizationSecurityProfile();
        $manager->applySector($profile, 'finance_bafin');

        $profileRepo = $this->createStub(OrganizationSecurityProfileRepository::class);
        $profileRepo->method('findForTenant')->willReturn($profile);

        $collector = new VariableCollector(
            $this->createStub(TenantPolicySettingRepository::class),
            $this->createStub(UserRepository::class),
            $profileRepo,
            $manager,
            new PolicyParameterVariables($params),
        );

        $vars = $collector->collectFor($this->makeRun($this->makeTenant(), []));

        // mfa_scope -> template_slot.interpolate policy.access.mfa_value
        self::assertSame('all', $vars['policy.access.mfa_value']);
        self::assertSame('dual_signoff', $vars['policy.governance.approval']);
    }

    #[Test]
    public function withoutProfileTheTextGetsTheCatalogueDefaultNotAPlaceholder(): void
    {
        $configRoot = \dirname(__DIR__, 3) . '/config';
        $params = new PolicyParameterCatalog($configRoot . '/policy_parameters');
        $baselines = new PolicyBaselineCatalog($configRoot . '/policy_baselines');
        $manager = new PolicyProfileManager(
            $params,
            $baselines,
            new PolicyParameterResolver($params),
            new PolicyBaselineApplier($baselines),
            new FrameworkCoverageEvaluator($params, new FrameworkConstraintChecker()),
        );
        $profileRepo = $this->createStub(OrganizationSecurityProfileRepository::class);
        $profileRepo->method('findForTenant')->willReturn(null);

        $vars = (new VariableCollector(
            $this->createStub(TenantPolicySettingRepository::class),
            $this->createStub(UserRepository::class),
            $profileRepo,
            $manager,
            new PolicyParameterVariables($params),
        ))->collectFor($this->makeRun($this->makeTenant(), []));

        self::assertSame('privileged_external', $vars['policy.access.mfa_value']);
    }

    #[Test]
    public function statesTheIntervalsOfTheDutyCalendar(): void
    {
        $tenant = $this->makeTenant();
        $duties = $this->createStub(RecurringDutyRepository::class);
        $duties->method('findByTenantKeyed')->willReturn([
            'access_review_campaign' => new RecurringDuty($tenant, 'access_review_campaign', 12, new \DateTimeImmutable('2027-01-01')),
        ]);

        $vars = (new VariableCollector(
            $this->createStub(TenantPolicySettingRepository::class),
            $this->createStub(UserRepository::class),
            recurringDuties: $duties,
        ))->collectFor($this->makeRun($tenant, []));

        // The organisation's interval from the calendar, else the catalogue default.
        self::assertSame(12, $vars['access.review_months']);
        self::assertSame(3, $vars['access.privileged_review_months']);
    }

    #[Test]
    public function theOrganisationRecordNamesTheOrganisationNotAnOlderTypedName(): void
    {
        $tenant = $this->makeTenant(legalName: 'TenantFallbackName GmbH');
        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_ORG_SCOPE => [
                'legal_name' => 'WizardOverride GmbH',
                'scope_statement' => 'All HQ operations and the Berlin DC.',
            ],
        ]);
        $collector = $this->makeCollector();

        $vars = $collector->collectFor($run);

        self::assertSame('TenantFallbackName GmbH', $vars['tenant.legal_name'], 'the record wins; a name typed in an older run only fills in when the record has none');
        self::assertSame('All HQ operations and the Berlin DC.', $vars['tenant.scope_statement']);
        self::assertSame(7, $vars['tenant.id']);
    }

    #[Test]
    public function fallsBackToTenantPolicySettingForScopeWhenNoInput(): void
    {
        $tenant = $this->makeTenant();

        $setting = new TenantPolicySetting();
        $setting->setKey('isms.scope_statement');
        $setting->setValue('Persisted scope.');

        $settingRepo = $this->createMock(TenantPolicySettingRepository::class);
        $settingRepo->method('findOneByTenantAndKey')
            ->willReturnCallback(
                static fn (Tenant $t, string $key): ?TenantPolicySetting => $key === 'isms.scope_statement'
                    ? $setting
                    : null,
            );

        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_ORG_SCOPE => [
                'legal_name' => 'Foo AG',
                // no scope_statement
            ],
        ]);
        $collector = $this->makeCollector($settingRepo);

        $vars = $collector->collectFor($run);

        self::assertSame('Persisted scope.', $vars['tenant.scope_statement']);
    }

    #[Test]
    public function resolvesRoleHolderNamesFromPersonIds(): void
    {
        $tenant = $this->makeTenant();
        $personRepo = $this->createStub(PersonRepository::class);
        $personRepoMap = [
            101 => $this->makePerson(101, 'Anna Lieber', $tenant),
            202 => $this->makePerson(202, 'Bernd Klee', $tenant),
        ];
        $personRepo->method('find')->willReturnCallback(static fn (mixed $id): ?object => $personRepoMap[$id] ?? null);
        // A User that happens to carry the same id must NOT win over the Person.
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('find')->willReturn($this->makeUser(101, 'Wrong', 'User', 'w@example.com', $tenant));

        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_ROLES => ['roles' => ['ciso' => 101, 'dpo' => 202]],
        ]);
        $vars = $this->makeCollector(userRepo: $userRepo, personRepo: $personRepo)->collectFor($run);

        self::assertSame('Anna Lieber', $vars['roles.ciso.fullName']);
        self::assertSame('Bernd Klee', $vars['roles.dpo.fullName']);
    }

    #[Test]
    public function fillsTheNamesPolicyTextsUseForTheSameValues(): void
    {
        $tenant = $this->makeTenant();
        $personRepo = $this->createStub(PersonRepository::class);
        $personRepo->method('find')->willReturnCallback(fn (mixed $id): ?object => match ($id) {
            101 => $this->makePerson(101, 'Anna Lieber', $tenant),
            303 => $this->makePerson(303, 'Carla Notfall', $tenant),
            default => null,
        });
        $userRepo = $this->createStub(UserRepository::class);
        $userRepo->method('find')->willReturnCallback(fn (mixed $id): ?object => match ($id) {
            11 => $this->makeUser(11, 'Gina', 'Geschäftsführung', 'gf@example.com', $tenant),
            12 => $this->makeUser(12, 'Vera', 'Vorstand', 'v@example.com', $tenant),
            default => null,
        });

        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_WELCOME => ['standards' => ['iso27001', 'bsi']],
            WizardStepKeys::STEP_ROLES => [
                'roles' => ['ciso' => 101, 'bcm_officer' => 303],
                'approval_chain' => [11, 12],
            ],
            WizardStepKeys::STEP_LIFECYCLE => ['review_interval_months' => 12],
        ]);
        $vars = $this->makeCollector(userRepo: $userRepo, personRepo: $personRepo)->collectFor($run);

        self::assertSame('Anna Lieber', $vars['roles.isb.fullName'], 'ISB = the CISO slot');
        self::assertSame('Carla Notfall', $vars['roles.notfallbeauftragter.fullName']);
        self::assertSame('Gina Geschäftsführung → Vera Vorstand', $vars['approval.chain']);
        self::assertSame(12, $vars['review.interval_months']);
        self::assertSame('ISO27001, BSI', $vars['standards_adopted_list']);
        self::assertSame(VariableCollector::BSI_KOMPENDIUM_EDITION, $vars['bsi.kompendium_edition']);
        self::assertMatchesRegularExpression('/^\d{2}\.\d{2}\.\d{4}$/', (string) $vars['generation_date']);
    }

    #[Test]
    public function roleHolderOfAnotherOrganisationIsNeverRendered(): void
    {
        $tenant = $this->makeTenant(7);
        $foreign = $this->makeTenant(8);
        $personRepo = $this->createStub(PersonRepository::class);
        $personRepoMap = [101 => $this->makePerson(101, 'Foreign Person', $foreign)];
        $personRepo->method('find')->willReturnCallback(static fn (mixed $id): ?object => $personRepoMap[$id] ?? null);
        $userRepo = $this->createStub(UserRepository::class);
        $userRepoMap = [303 => $this->makeUser(303, 'Foreign', 'User', 'f@example.com', $foreign)];
        $userRepo->method('find')->willReturnCallback(static fn (mixed $id): ?object => $userRepoMap[$id] ?? null);

        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_ROLES => ['roles' => ['ciso' => 101, 'dpo' => 303]],
        ]);
        $vars = $this->makeCollector(userRepo: $userRepo, personRepo: $personRepo)->collectFor($run);

        self::assertNull($vars['roles.ciso.fullName'], 'foreign Person rendered into a policy');
        self::assertNull($vars['roles.dpo.fullName'], 'foreign legacy User rendered into a policy');
    }

    #[Test]
    public function legacyUserIdFallsBackOnlyWithinTheRunOrganisation(): void
    {
        $tenant = $this->makeTenant();
        $userRepo = $this->createStub(UserRepository::class);
        $userRepoMap = [404 => $this->makeUser(404, 'Legacy', 'Owner', 'l@example.com', $tenant)];
        $userRepo->method('find')->willReturnCallback(static fn (mixed $id): ?object => $userRepoMap[$id] ?? null);

        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_ROLES => ['roles' => ['ciso' => 404]],
        ]);
        $vars = $this->makeCollector(userRepo: $userRepo, personRepo: $this->createStub(PersonRepository::class))
            ->collectFor($run);

        self::assertSame('Legacy Owner', $vars['roles.ciso.fullName']);
    }

    #[Test]
    public function pullsRiskAndOperationalBaselineSlots(): void
    {
        $tenant = $this->makeTenant();
        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_RISK_CLASSIFICATION => [
                'risk_appetite_tier' => 2,
                'data_classification_levels' => 4,
            ],
            WizardStepKeys::STEP_OPERATIONAL_BASELINES => [
                'crypto_allowlist' => ['AES-256', 'RSA-2048'],
                'backup_rpo_hours' => 4,
            ],
            // The key LifecycleStep really stores (it once read `review_interval_months`,
            // which the step never writes, so {{ review.interval_months }} stayed open).
            WizardStepKeys::STEP_LIFECYCLE => [
                'default_review_interval_months' => 18,
            ],
        ]);
        $collector = $this->makeCollector();

        $vars = $collector->collectFor($run);

        self::assertSame(2, $vars['risk.appetite_tier']);
        self::assertSame(4, $vars['risk.classification_levels']);
        self::assertSame('AES-256, RSA-2048', $vars['crypto.algorithms']);
        self::assertSame(4, $vars['backup.rpo_hours']);
        self::assertSame(18, $vars['lifecycle.review_interval_months']);
        self::assertSame(18, $vars['review.interval_months']);
    }

    #[Test]
    public function collectsAllTenOperationalBaselinesAsSubstitutionVars(): void
    {
        $tenant = $this->makeTenant();
        $run = $this->makeRun($tenant, [
            WizardStepKeys::STEP_OPERATIONAL_BASELINES => [
                // pre-existing 4
                'crypto_allowlist' => ['AES-256', 'RSA-2048'],
                'backup_rpo_hours' => 4,
                'patch_sla_hours' => ['critical' => 4, 'high' => 24, 'medium' => 168],
                'continuity_rto_hours' => ['mission_critical' => 2, 'important' => 8],
                // 6 added in #829
                'logging_retention_months' => ['security' => 12, 'app' => 3, 'system' => 3],
                'vuln_scan_cadence' => ['external_cadence' => 'monthly', 'internal_cadence' => 'weekly'],
                'working_modes' => ['office', 'hybrid'],
                'cloud_onprem_mix_pct' => 50,
            ],
        ]);
        $collector = $this->makeCollector();

        $vars = $collector->collectFor($run);

        // pre-existing 4 — now ALL exposed (patch + continuity were the gap)
        self::assertSame('AES-256, RSA-2048', $vars['crypto.algorithms']);
        self::assertSame(4, $vars['backup.rpo_hours']);
        self::assertSame(4, $vars['patch.sla_critical_hours']);
        self::assertSame(24, $vars['patch.sla_high_hours']);
        self::assertSame(168, $vars['patch.sla_medium_hours']);
        self::assertSame('mission_critical: 2h, important: 8h', $vars['continuity.rto_summary']);

        // 6 added in #829
        self::assertSame(12, $vars['logging.retention_security_months']);
        self::assertSame(3, $vars['logging.retention_app_months']);
        self::assertSame(3, $vars['logging.retention_system_months']);
        self::assertSame('monthly', $vars['vuln.scan_external_cadence']);
        self::assertSame('weekly', $vars['vuln.scan_internal_cadence']);
        self::assertSame('office, hybrid', $vars['working.modes']);
        self::assertSame(50, $vars['cloud.onprem_mix_pct']);
    }

    #[Test]
    public function dropsKeysWithNoSourceSoNoLeftoverMarkers(): void
    {
        $tenant = $this->makeTenant(legalName: null, name: null);
        $run = $this->makeRun($tenant, []);
        $collector = $this->makeCollector();

        $vars = $collector->collectFor($run);

        // tenant.legal_name has no source whatsoever → omitted entirely.
        self::assertArrayNotHasKey('tenant.legal_name', $vars);
        // role-fullName slots should also be absent.
        self::assertArrayNotHasKey('roles.ciso.fullName', $vars);
        self::assertArrayNotHasKey('roles.dpo.fullName', $vars);
    }
}
