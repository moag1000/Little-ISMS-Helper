<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard\Step;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\Step\OrganisationScopeStep;
use App\Service\PolicyWizard\WizardStepKeys;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The organisation scope step does not ask for the organisation's name or address: the name comes
 * from the organisation record (shown read-only), an address or a list of sites reaches no text.
 */
#[AllowMockObjectsWithoutExpectations]
final class OrganisationScopeStepPrefillTest extends TestCase
{
    private function makeUser(int $id = 42, array $roles = ['ROLE_USER']): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);
        $user->method('getRoles')->willReturn($roles);
        return $user;
    }

    private function makeTenant(int $id, ?string $legalName, ?string $name): Tenant
    {
        $tenant = $this->createStub(Tenant::class);
        $tenant->method('getId')->willReturn($id);
        $tenant->method('getLegalName')->willReturn($legalName);
        $tenant->method('getName')->willReturn($name);
        return $tenant;
    }

    private function makeRun(?Tenant $tenant, ?User $user, array $persisted = []): WizardRun
    {
        $run = new WizardRun();
        if ($tenant instanceof Tenant) {
            $run->setTenant($tenant);
        }
        if ($user instanceof User) {
            $run->setStartedByUser($user);
        }
        $run->setMode(WizardStepKeys::MODE_FULL);
        $run->setStep(WizardStepKeys::STEP_ORG_SCOPE);
        if ($persisted !== []) {
            $run->setInputs([WizardStepKeys::STEP_ORG_SCOPE => $persisted]);
        }
        return $run;
    }

    #[Test]
    public function theOrganisationNameComesFromTheRecordNotFromAnInput(): void
    {
        $step = new OrganisationScopeStep();

        $defaults = $step->defaults($this->makeRun($this->makeTenant(1, 'ACME GmbH & Co. KG', 'ACME'), $this->makeUser()));
        self::assertSame('ACME GmbH & Co. KG', $defaults['organisation_name']);

        $defaults = $step->defaults($this->makeRun($this->makeTenant(2, null, 'Plain-Name AG'), $this->makeUser()));
        self::assertSame('Plain-Name AG', $defaults['organisation_name']);

        $defaults = $step->defaults(new WizardRun());
        self::assertNull($defaults['organisation_name']);
    }

    #[Test]
    public function onlyTheScopeStatementIsAskedAndKept(): void
    {
        $run = $this->makeRun($this->makeTenant(3, 'ACME GmbH', 'ACME'), $this->makeUser());
        $result = (new OrganisationScopeStep())->validate($run, [
            'scope_statement' => 'Alle Geschäftsprozesse und IT-Systeme der ACME GmbH am Standort Bonn.',
            'legal_name' => 'Typed Name',
            'primary_address' => 'Somewhere 1',
            'site_ids' => [1],
        ]);

        self::assertSame([], $result['errors']);
        self::assertSame(['scope_statement', 'climate_change_wording'], array_keys($result['normalised_input']));
    }
}
