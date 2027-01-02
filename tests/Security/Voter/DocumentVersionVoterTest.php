<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\DocumentVersion;
use App\Entity\Tenant;
use App\Security\Voter\DocumentVersionVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Document versions are immutable evidence: same-tenant read, never delete, no role bypass.
 */
final class DocumentVersionVoterTest extends TestCase
{
    private DocumentVersionVoter $voter;

    protected function setUp(): void
    {
        $this->voter = new DocumentVersionVoter();
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $versionTenant, string $attribute): int
    {
        $version = new DocumentVersion();
        $version->setTenant($versionTenant);

        return $this->voter->vote(VoterTestHelper::token(VoterTestHelper::user(10, $roles, $userTenant)), $version, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function readAttributes(): array
    {
        return ['view' => [DocumentVersionVoter::VIEW], 'download' => [DocumentVersionVoter::DOWNLOAD]];
    }

    #[Test]
    #[DataProvider('readAttributes')]
    public function sameTenantReadsWithAnyRole(string $attribute): void
    {
        $tenant = VoterTestHelper::tenant(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $tenant, $tenant, $attribute));
    }

    #[Test]
    #[DataProvider('readAttributes')]
    public function sameTenantIsComparedById(string $attribute): void
    {
        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote(['ROLE_USER'], VoterTestHelper::tenant(1), VoterTestHelper::tenant(1), $attribute),
        );
    }

    #[Test]
    #[DataProvider('readAttributes')]
    public function otherTenantIsDeniedForEveryRole(string $attribute): void
    {
        foreach (['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_GROUP_CISO'] as $role) {
            self::assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->vote([$role], VoterTestHelper::tenant(1), VoterTestHelper::tenant(2), $attribute),
                $role,
            );
        }
    }

    #[Test]
    #[DataProvider('readAttributes')]
    public function missingTenantFailsClosed(string $attribute): void
    {
        $tenant = VoterTestHelper::tenant(1);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, $tenant, $attribute));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $tenant, null, $attribute));
    }

    #[Test]
    public function deleteIsAlwaysDenied(): void
    {
        $tenant = VoterTestHelper::tenant(1);

        foreach (['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $tenant, $tenant, DocumentVersionVoter::DELETE), $role);
        }
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), new DocumentVersion(), [DocumentVersionVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $tenant = VoterTestHelper::tenant(1);
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], $tenant));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new DocumentVersion(), ['edit']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [DocumentVersionVoter::VIEW]));
    }
}
