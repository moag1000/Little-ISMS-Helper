<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint\Rule\Global;

use App\AlvaHint\Rule\Global\LeitungSelbstVergebenZweitesKontoRule;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1758: somebody gave themselves Leitung as the only account; later accounts make the exception questionable. */
final class LeitungSelbstVergebenZweitesKontoRuleTest extends TestCase
{
    private function tenant(): Tenant
    {
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, 7);

        return $tenant;
    }

    private function user(Tenant $tenant, bool $selfGranted = true, bool $leitung = true, bool $confirmed = false): User
    {
        $user = (new User())->setEmail('solo@example.com')->setTenant($tenant)->setIsActive(true)
            ->setRoles($leitung ? ['ROLE_ADMIN', 'ROLE_TOP_MGMT'] : ['ROLE_ADMIN']);
        if ($selfGranted) {
            $user->setTopManagementSelfGrantedAt(new \DateTimeImmutable('-3 days'));
        }
        if ($confirmed) {
            $user->setTopManagementSplitConfirmedAt(new \DateTimeImmutable());
        }

        return $user;
    }

    /** @param int $activeInTenant active accounts of the organisation including the person */
    private function rule(int $activeInTenant): LeitungSelbstVergebenZweitesKontoRule
    {
        $repo = $this->createStub(UserRepository::class);
        $repo->method('countActiveByTenant')->willReturn($activeInTenant);

        return new LeitungSelbstVergebenZweitesKontoRule($repo);
    }

    #[Test]
    public function aloneThereIsNoHint(): void
    {
        $tenant = $this->tenant();
        self::assertNull($this->rule(1)->evaluate($tenant, $this->user($tenant)));
    }

    #[Test]
    public function aSecondActiveAccountMakesTheHint(): void
    {
        $tenant = $this->tenant();
        $hint = $this->rule(2)->evaluate($tenant, $this->user($tenant));

        self::assertNotNull($hint);
        self::assertSame('app_leitung_split_confirm', $hint->actionRoute);
        self::assertSame('POST', $hint->actionMethod);
    }

    #[Test]
    public function aDeactivatedSecondAccountMakesNoHint(): void
    {
        // countActiveByTenant counts active accounts only: the deactivated colleague is not in the number.
        $tenant = $this->tenant();
        self::assertNull($this->rule(1)->evaluate($tenant, $this->user($tenant)));
    }

    #[Test]
    public function leitungGivenByAnotherPersonMakesNoHint(): void
    {
        $tenant = $this->tenant();
        self::assertNull($this->rule(3)->evaluate($tenant, $this->user($tenant, selfGranted: false)));
    }

    #[Test]
    public function aConfirmedSplitMakesNoHint(): void
    {
        $tenant = $this->tenant();
        self::assertNull($this->rule(3)->evaluate($tenant, $this->user($tenant, confirmed: true)));
    }

    #[Test]
    public function withdrawnLeitungEndsTheNote(): void
    {
        $tenant = $this->tenant();
        $user = $this->user($tenant);
        $user->setRoles(['ROLE_ADMIN']);

        self::assertNull($user->getTopManagementSelfGrantedAt(), 'losing the role forgets the self-grant');
        self::assertNull($this->rule(3)->evaluate($tenant, $user));
    }

    #[Test]
    public function anAccountOfAnotherOrganisationGetsNoHint(): void
    {
        $tenant = $this->tenant();
        $other = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($other, 8);

        self::assertNull($this->rule(3)->evaluate($tenant, $this->user($other)));
    }
}
