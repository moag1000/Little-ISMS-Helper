<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Fte\FteTrackingMetric;
use App\Entity\Tenant;
use App\Security\Voter\FteTrackingVoter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * FTE tracking: view needs ROLE_MANAGER, calibrate ROLE_ADMIN, a metric only in its own tenant.
 */
final class FteTrackingVoterTest extends TestCase
{
    private Tenant $tenant;
    private Tenant $foreign;
    private FteTrackingVoter $voter;

    protected function setUp(): void
    {
        $this->tenant = VoterTestHelper::tenant(1);
        $this->foreign = VoterTestHelper::tenant(2);
        $this->voter = new FteTrackingVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $metricTenant, string $attribute): int
    {
        $subject = null;
        if ($metricTenant instanceof Tenant) {
            $subject = new FteTrackingMetric();
            $subject->setTenant($metricTenant);
        }

        return $this->voter->vote(VoterTestHelper::token(VoterTestHelper::user(10, $roles, $userTenant)), $subject, [$attribute]);
    }

    #[Test]
    public function viewNeedsManager(): void
    {
        foreach (['ROLE_MANAGER', 'ROLE_ISB', 'ROLE_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->tenant, $this->tenant, FteTrackingVoter::VIEW), $role);
        }
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_TOP_MGMT'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->tenant, $this->tenant, FteTrackingVoter::VIEW), $role);
        }
    }

    #[Test]
    public function calibrateNeedsAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_ADMIN'], $this->tenant, $this->tenant, FteTrackingVoter::CALIBRATE));
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_CISO'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->tenant, $this->tenant, FteTrackingVoter::CALIBRATE), $role);
        }
    }

    #[Test]
    public function withoutSubjectOnlyTheRoleDecides(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_MANAGER'], $this->tenant, null, FteTrackingVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], $this->tenant, null, FteTrackingVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_MANAGER'], $this->tenant, null, FteTrackingVoter::CALIBRATE));
    }

    #[Test]
    public function metricOfAnotherTenantIsDeniedForEveryRole(): void
    {
        foreach ([FteTrackingVoter::VIEW, FteTrackingVoter::CALIBRATE] as $attribute) {
            foreach (['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] as $role) {
                self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->tenant, $this->foreign, $attribute), $role . ' ' . $attribute);
            }
        }
    }

    #[Test]
    public function userWithoutTenantFailsClosedOnAMetric(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, $this->tenant, FteTrackingVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), null, [FteTrackingVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->tenant));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, ['fte_tracking_delete']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [FteTrackingVoter::VIEW]));
    }
}
