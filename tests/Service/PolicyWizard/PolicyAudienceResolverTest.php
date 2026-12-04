<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\PolicyWizard\PolicyAudienceResolver;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use App\Tests\Support\ResolvedSecurityConfig;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see PolicyAudienceResolver}.
 *
 * Audience-resolution priority order (per W3-L spec):
 *  1. explicit `_audience` override on Document.substitutionVariables
 *  2. PolicyTemplate.topic heuristic (TOPIC_AUDIENCE_MAP)
 *  3. fallback: every active user in the document's tenant
 */
#[AllowMockObjectsWithoutExpectations]
final class PolicyAudienceResolverTest extends TestCase
{
    private function makeTenant(int $id = 7): Tenant
    {
        $tenant = $this->createStub(Tenant::class);
        $tenant->method('getId')->willReturn($id);
        return $tenant;
    }

    /**
     * @param list<string> $roles
     */
    private function makeUser(int $id, Tenant $tenant, array $roles = ['ROLE_USER'], bool $active = true): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);
        $user->method('getTenant')->willReturn($tenant);
        $user->method('getRoles')->willReturn($roles);
        $user->method('isActive')->willReturn($active);
        return $user;
    }

    private function makeTemplate(?string $topic): PolicyTemplate
    {
        $template = $this->createStub(PolicyTemplate::class);
        $template->method('getTopic')->willReturn($topic);
        return $template;
    }

    private function makeDocument(
        Tenant $tenant,
        ?PolicyTemplate $template = null,
        ?array $substitutionVariables = null,
    ): Document {
        $doc = $this->createStub(Document::class);
        $doc->method('getTenant')->willReturn($tenant);
        $doc->method('getGeneratedFromTemplate')->willReturn($template);
        $doc->method('getSubstitutionVariables')->willReturn($substitutionVariables);
        $doc->method('getAcknowledgementAudience')->willReturn(new \Doctrine\Common\Collections\ArrayCollection());
        return $doc;
    }

    #[Test]
    public function defaultFallbackIsAllActiveUsersInTenant(): void
    {
        $tenant = $this->makeTenant();
        $userA = $this->makeUser(1, $tenant);
        $userB = $this->makeUser(2, $tenant);
        $userOtherTenant = $this->makeUser(3, $this->makeTenant(99));

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('findActiveUsers')->willReturn([$userA, $userB, $userOtherTenant]);

        $resolver = new PolicyAudienceResolver($userRepo);
        $audience = $resolver->resolveAudience($this->makeDocument($tenant));

        $ids = array_map(static fn (User $u): ?int => $u->getId(), $audience);
        self::assertSame([1, 2], $ids, 'Other-tenant user must be filtered out.');
    }

    #[Test]
    public function topicHeuristicNarrowsCryptographyToAdministrators(): void
    {
        $tenant = $this->makeTenant();
        $userPlain = $this->makeUser(1, $tenant, ['ROLE_USER']);
        $userAdmin = $this->makeUser(2, $tenant, ['ROLE_USER', 'ROLE_ADMIN']);
        $userSuper = $this->makeUser(3, $tenant, ['ROLE_SUPER_ADMIN']);

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('findActiveUsers')->willReturn([$userPlain, $userAdmin, $userSuper]);

        $resolver = new PolicyAudienceResolver($userRepo, new RoleHierarchy(['ROLE_SUPER_ADMIN' => ['ROLE_ADMIN']]));
        $audience = $resolver->resolveAudience(
            $this->makeDocument($tenant, $this->makeTemplate('cryptography')),
        );

        $ids = array_map(static fn (User $u): ?int => $u->getId(), $audience);
        sort($ids);
        self::assertSame([2, 3], $ids, 'Cryptography goes to the administrators, super admins included (hierarchy).');
    }

    #[Test]
    public function privacyPolicyGoesToEverybodyNotTheDpoAlone(): void
    {
        $tenant = $this->makeTenant();
        $userDpo = $this->makeUser(1, $tenant, ['ROLE_USER', 'ROLE_DPO']);
        $userPlain = $this->makeUser(2, $tenant, ['ROLE_USER']);

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('findActiveUsers')->willReturn([$userDpo, $userPlain]);

        $resolver = new PolicyAudienceResolver($userRepo);
        $audience = $resolver->resolveAudience(
            $this->makeDocument($tenant, $this->makeTemplate('privacy_pii')),
        );

        $ids = array_map(static fn (User $u): ?int => $u->getId(), $audience);
        sort($ids);
        self::assertSame([1, 2], $ids, 'Everybody handling personal data acknowledges the privacy policy.');
    }

    /** A topic mapped to a role nobody can hold has nobody to acknowledge it (ROLE_DEVELOPER did that). */
    #[Test]
    public function everyTopicAudienceRoleExistsInSecurityYaml(): void
    {
        $known = [];
        foreach (ResolvedSecurityConfig::security('prod')['role_hierarchy'] ?? [] as $role => $inherited) {
            $known[] = $role;
            array_push($known, ...(array) $inherited);
        }
        $map = (new \ReflectionClassConstant(PolicyAudienceResolver::class, 'TOPIC_AUDIENCE_MAP'))->getValue();
        foreach ($map as $topic => $roles) {
            foreach ($roles as $role) {
                self::assertContains($role, $known, "{$topic}: {$role} is not a role of security.yaml");
            }
        }
    }

    #[Test]
    public function explicitAudienceOverrideTakesPriority(): void
    {
        $tenant = $this->makeTenant();
        $userA = $this->makeUser(1, $tenant);
        $userB = $this->makeUser(2, $tenant);
        $userC = $this->makeUser(3, $tenant);

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('findActiveUsers')->willReturn([$userA, $userB, $userC]);
        $userRepo->method('find')->willReturnCallback(static function (int $id) use ($userA, $userB, $userC): ?User {
            return match ($id) {
                1 => $userA,
                2 => $userB,
                3 => $userC,
                default => null,
            };
        });

        // Override carries explicit user IDs — even though the topic
        // would default to "everyone", the override wins.
        $document = $this->makeDocument(
            $tenant,
            $this->makeTemplate('hr_security'),
            ['_audience' => [1, 3]],
        );

        $resolver = new PolicyAudienceResolver($userRepo);
        $audience = $resolver->resolveAudience($document);

        $ids = array_map(static fn (User $u): ?int => $u->getId(), $audience);
        sort($ids);
        self::assertSame([1, 3], $ids, 'Explicit user-ID override wins over topic heuristic.');
    }

    #[Test]
    public function unknownTopicFallsBackToAllActiveUsers(): void
    {
        $tenant = $this->makeTenant();
        $userA = $this->makeUser(1, $tenant);
        $userB = $this->makeUser(2, $tenant, ['ROLE_USER', 'ROLE_DPO']);

        $userRepo = $this->createMock(UserRepository::class);
        $userRepo->method('findActiveUsers')->willReturn([$userA, $userB]);

        $resolver = new PolicyAudienceResolver($userRepo);
        // `acceptable_use` is intentionally NOT in TOPIC_AUDIENCE_MAP —
        // everyone gets it.
        $audience = $resolver->resolveAudience(
            $this->makeDocument($tenant, $this->makeTemplate('acceptable_use')),
        );

        self::assertCount(2, $audience);
    }
}
