<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter\Authority;

use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\Tenant;
use App\Entity\User;
use App\Security\Voter\Authority\Nis2RegistrationProfileVoter;
use App\Service\Responsibility\ResponsibilityResolver;
use App\Tests\Security\Voter\VoterTestHelper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * The registration deadline reaches the named contacts, ISB and CISO; "Als gemeldet
 * markieren" is their act too (#1598), not an admin-only one. Whoever may not edit
 * the profile may not close it either.
 */
final class Nis2RegistrationProfileVoterTest extends TestCase
{
    #[Test]
    public function whoeverTheDeadlineReachesMayMarkTheRegistrationReported(): void
    {
        $tenant = $this->tenant(1);
        $profile = (new Nis2RegistrationProfile())->setTenant($tenant);
        $contact = (new User())->setRoles(['ROLE_USER'])->setTenant($tenant);
        $stranger = (new User())->setRoles(['ROLE_USER'])->setTenant($tenant);

        $resolver = $this->createStub(ResponsibilityResolver::class);
        $resolver->method('isResponsibleFor')->willReturnCallback(static fn (User $u): bool => $u === $contact);
        $voter = new Nis2RegistrationProfileVoter(VoterTestHelper::createRoleHierarchy(), $resolver);

        foreach ([Nis2RegistrationProfileVoter::EDIT, Nis2RegistrationProfileVoter::MARK_REPORTED] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token($contact), $profile, [$attribute]), 'named contact: ' . $attribute);
            self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token($stranger), $profile, [$attribute]), 'stranger: ' . $attribute);
            foreach (['ROLE_ISB', 'ROLE_CISO', 'ROLE_COMPLIANCE_MANAGER', 'ROLE_ADMIN'] as $role) {
                $user = (new User())->setRoles([$role])->setTenant($tenant);
                self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token($user), $profile, [$attribute]), $role . ': ' . $attribute);
            }
        }
    }

    #[Test]
    public function aContactOfAnotherOrganisationMayNotMarkItReported(): void
    {
        $profile = (new Nis2RegistrationProfile())->setTenant($this->tenant(1));
        $foreign = (new User())->setRoles(['ROLE_ISB'])->setTenant($this->tenant(2));
        $resolver = $this->createStub(ResponsibilityResolver::class);
        $resolver->method('isResponsibleFor')->willReturn(true);
        $voter = new Nis2RegistrationProfileVoter(VoterTestHelper::createRoleHierarchy(), $resolver);

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token($foreign), $profile, [Nis2RegistrationProfileVoter::MARK_REPORTED]));
    }

    private function tenant(int $id): Tenant
    {
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, $id);

        return $tenant;
    }

    private function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
