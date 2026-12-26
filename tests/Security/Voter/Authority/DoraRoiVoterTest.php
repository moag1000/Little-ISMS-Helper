<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter\Authority;

use App\AlvaHint\Rule\Global\DoraRoiExportDueRule;
use App\Entity\Authority\DoraRegisterOfInformation;
use App\Entity\Tenant;
use App\Entity\User;
use App\Security\Voter\Authority\DoraRoiVoter;
use App\Tests\Security\Voter\VoterTestHelper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The export-due hint reaches managers (DoraRoiExportDueRule); "Als eingereicht markieren" is their act too,
 * not an admin-only one (#1598 pattern). Who may export may also record the authority's confirmation.
 */
final class DoraRoiVoterTest extends TestCase
{
    #[Test]
    public function whoeverMayExportMayAlsoMarkItSubmitted(): void
    {
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, 1);
        $register = (new DoraRegisterOfInformation())->setTenant($tenant);
        $voter = new DoraRoiVoter(VoterTestHelper::createRoleHierarchy());

        foreach (['ROLE_MANAGER', 'ROLE_CISO', 'ROLE_COMPLIANCE_MANAGER', 'ROLE_ADMIN'] as $role) {
            $user = (new User())->setRoles([$role])->setTenant($tenant);
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token($user), $register, [DoraRoiVoter::EXPORT]), $role . ' export');
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token($user), $register, [DoraRoiVoter::MARK_SUBMITTED]), $role . ' mark submitted');
        }

        $plain = (new User())->setRoles(['ROLE_USER'])->setTenant($tenant);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token($plain), $register, [DoraRoiVoter::MARK_SUBMITTED]));

        $foreign = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($foreign, 2);
        $other = (new User())->setRoles(['ROLE_MANAGER'])->setTenant($foreign);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token($other), $register, [DoraRoiVoter::MARK_SUBMITTED]));
    }

    #[Test]
    public function theHintAndTheActionShareTheirRole(): void
    {
        $source = (string) file_get_contents((new \ReflectionClass(DoraRoiExportDueRule::class))->getFileName());
        self::assertStringContainsString("requiredRoles: ['ROLE_MANAGER']", $source, 'the hint reaches managers: change both together');
    }

    private function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
