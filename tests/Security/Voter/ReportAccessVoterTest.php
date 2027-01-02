<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Security\Persona\PersonaResolver;
use App\Security\Voter\ReportAccessVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Report downloads follow the persona table: auditors get the audit reports (not the board
 * one-pager or trend), operational personas and top management everything, plain users nothing.
 */
final class ReportAccessVoterTest extends TestCase
{
    private const array AUDIT = [
        ReportAccessVoter::AUDIT_PACKAGE,
        ReportAccessVoter::CERTIFICATION_BUNDLE,
        ReportAccessVoter::CERTIFICATION_READINESS,
        ReportAccessVoter::EVIDENCE_PACKAGE,
        ReportAccessVoter::REVIEW_OUTPUT,
    ];

    private const array ALL = [
        ReportAccessVoter::AUDIT_PACKAGE,
        ReportAccessVoter::CERTIFICATION_BUNDLE,
        ReportAccessVoter::CERTIFICATION_READINESS,
        ReportAccessVoter::EVIDENCE_PACKAGE,
        ReportAccessVoter::BOARD_ONE_PAGER,
        ReportAccessVoter::REVIEW_OUTPUT,
        ReportAccessVoter::QUARTERLY_TREND,
    ];

    private ReportAccessVoter $voter;

    protected function setUp(): void
    {
        $this->voter = new ReportAccessVoter(new PersonaResolver(VoterTestHelper::createRoleHierarchy()));
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, string $attribute): int
    {
        $user = new InMemoryUser('person', null, $roles);

        return $this->voter->vote(new UsernamePasswordToken($user, 'main', $roles), null, [$attribute]);
    }

    /**
     * @return array<string, array{list<string>, list<string>}>
     */
    public static function allowedReports(): array
    {
        return [
            'plain user' => [['ROLE_USER'], []],
            'auditor' => [['ROLE_AUDITOR'], self::AUDIT],
            // Top management reaches ROLE_AUDITOR (read), so it also gets the audit exports.
            'top management' => [['ROLE_TOP_MGMT'], self::ALL],
            'Konzern auditor' => [['ROLE_KONZERN_AUDITOR'], self::AUDIT],
            'manager' => [['ROLE_MANAGER'], self::ALL],
            'ISB' => [['ROLE_ISB'], self::ALL],
            'admin' => [['ROLE_ADMIN'], self::ALL],
        ];
    }

    /**
     * @param list<string> $roles
     * @param list<string> $allowed
     */
    #[Test]
    #[DataProvider('allowedReports')]
    public function eachPersonaGetsExactlyItsReports(array $roles, array $allowed): void
    {
        foreach (self::ALL as $report) {
            self::assertSame(
                in_array($report, $allowed, true) ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED,
                $this->vote($roles, $report),
                implode(',', $roles) . ' ' . $report,
            );
        }
    }

    #[Test]
    public function auditorDoesNotGetTheBoardReports(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_AUDITOR'], ReportAccessVoter::BOARD_ONE_PAGER));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_AUDITOR'], ReportAccessVoter::QUARTERLY_TREND));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), null, [ReportAccessVoter::AUDIT_PACKAGE]));
    }

    #[Test]
    public function unknownAttributeAbstains(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(['ROLE_ADMIN'], 'REPORT_UNKNOWN'));
    }
}
