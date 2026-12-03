<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint\Rule\Global;

use App\AlvaHint\Rule\Global\KeineLeitungBenanntRule;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1208: after the update nobody holds ROLE_TOP_MGMT and approvals wait silently. */
final class KeineLeitungBenanntRuleTest extends TestCase
{
    private function rule(int $holders): KeineLeitungBenanntRule
    {
        $repo = $this->createMock(UserRepository::class);
        $repo->expects(self::once())
            ->method('countActiveInTenantHoldingAny')
            ->with(self::isInstanceOf(Tenant::class), ['ROLE_TOP_MGMT'])
            ->willReturn($holders);

        return new KeineLeitungBenanntRule($repo);
    }

    #[Test]
    public function hintsToAdminsWhenNobodyHoldsTheRole(): void
    {
        $hint = $this->rule(0)->evaluate(new Tenant(), new User());

        self::assertNotNull($hint);
        self::assertSame('global.keine_leitung_benannt', $hint->key);
        self::assertSame('user_management_index', $hint->actionRoute);
        self::assertSame(['ROLE_ADMIN'], $hint->requiredRoles);
    }

    #[Test]
    public function silentWhenSomeoneHoldsTheRole(): void
    {
        self::assertNull($this->rule(1)->evaluate(new Tenant(), new User()));
    }
}
