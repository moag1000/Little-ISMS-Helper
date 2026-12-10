<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Document;
use App\Lifecycle\Config\LifecycleConfigResolverInterface;
use App\Security\Authority\ExplicitRole;
use App\Security\Voter\LifecycleVoter;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use PHPUnit\Framework\Attributes\Test;

class LifecycleVoterTest extends TestCase
{
    #[Test]
    public function testGrantsWhenUserHasRequiredRole(): void
    {
        $voter = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_MANAGER']);
        $result = $voter->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']);
        $this->assertSame(Voter::ACCESS_GRANTED, $result);
    }

    #[Test]
    public function testDeniesWhenUserMissingRole(): void
    {
        $voter = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_USER']);
        $result = $voter->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']);
        $this->assertSame(Voter::ACCESS_DENIED, $result);
    }

    #[Test]
    public function testEmptyRolesListDeniesAll(): void
    {
        $voter = $this->makeVoter(yamlRoles: [], userRoles: ['ROLE_ADMIN']);
        $result = $voter->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']);
        $this->assertSame(Voter::ACCESS_DENIED, $result);
    }

    #[Test]
    public function testAbstainsOnNonLifecycleAttribute(): void
    {
        $voter = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_MANAGER']);
        $result = $voter->vote($this->mockToken(), new Document(), ['ROLE_ADMIN']);
        $this->assertSame(Voter::ACCESS_ABSTAIN, $result);
    }

    #[Test]
    public function responsiblePersonMayFireATransitionMarkedResponsible(): void
    {
        // S15: isms_objective achieve — manager OR the objective's responsible person.
        $voter = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_USER', 'RECORD_RESPONSIBLE'], responsible: true);
        $this->assertSame(Voter::ACCESS_GRANTED, $voter->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']));

        $notResponsible = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_USER'], responsible: true);
        $this->assertSame(Voter::ACCESS_DENIED, $notResponsible->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']));

        $unmarked = $this->makeVoter(yamlRoles: ['ROLE_MANAGER'], userRoles: ['ROLE_USER', 'RECORD_RESPONSIBLE']);
        $this->assertSame(Voter::ACCESS_DENIED, $unmarked->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.approve']));
    }

    #[Test]
    public function aReadOnlyReviewerIsNotMeantByAStepOpenToEveryUser(): void
    {
        $step = ['ROLE_USER'];
        $reviewer = $this->makeVoter($step, ['ROLE_USER', 'ROLE_AUDITOR']);
        $this->assertSame(Voter::ACCESS_DENIED, $reviewer->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.submit']));

        $auditorWhoManages = $this->makeVoter($step, ['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER']);
        $this->assertSame(Voter::ACCESS_GRANTED, $auditorWhoManages->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.submit']));

        $plain = $this->makeVoter($step, ['ROLE_USER']);
        $this->assertSame(Voter::ACCESS_GRANTED, $plain->vote($this->mockToken(), new Document(), ['lifecycle.document_lifecycle.submit']));
    }

    #[Test]
    public function aStepReservedForTheDpoNeedsTheAssignedRoleNotAdminInheritance(): void
    {
        $hierarchy = new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_DPO', 'ROLE_MANAGER']]);
        $explicit = new ExplicitRole($hierarchy);
        $resolver = $this->createStub(LifecycleConfigResolverInterface::class);
        $resolver->method('resolve')->willReturn(['roles' => ['ROLE_DPO']]);

        $voterFor = function (array $assigned) use ($hierarchy, $resolver, $explicit): LifecycleVoter {
            $decisions = $this->createStub(AccessDecisionManagerInterface::class);
            $decisions->method('decide')->willReturnCallback(
                static fn (TokenInterface $t, array $attrs): bool => in_array($attrs[0], $hierarchy->getReachableRoleNames($assigned), true),
            );

            return new LifecycleVoter($decisions, $resolver, $explicit);
        };
        $tokenOf = function (array $assigned): TokenInterface {
            $token = $this->createStub(TokenInterface::class);
            $token->method('getRoleNames')->willReturn($assigned);

            return $token;
        };
        $attribute = ['lifecycle.document_lifecycle.approve'];

        $this->assertSame(Voter::ACCESS_DENIED, $voterFor(['ROLE_ADMIN'])->vote($tokenOf(['ROLE_ADMIN']), new Document(), $attribute));
        $this->assertSame(Voter::ACCESS_GRANTED, $voterFor(['ROLE_DPO'])->vote($tokenOf(['ROLE_DPO']), new Document(), $attribute));
    }

    private function makeVoter(array $yamlRoles, array $userRoles, bool $responsible = false): LifecycleVoter
    {
        $resolver = $this->createStub(LifecycleConfigResolverInterface::class);
        $resolver->method('resolve')->willReturn(['roles' => $yamlRoles] + ($responsible ? ['responsible' => true] : []));

        $decisions = $this->createStub(AccessDecisionManagerInterface::class);
        $decisions->method('decide')->willReturnCallback(
            fn (TokenInterface $token, array $attributes) => in_array($attributes[0], $userRoles, true),
        );

        return new LifecycleVoter($decisions, $resolver);
    }

    private function mockToken(): TokenInterface
    {
        return $this->createStub(TokenInterface::class);
    }
}
