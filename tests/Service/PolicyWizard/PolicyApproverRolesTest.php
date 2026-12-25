<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Security\RoleNames;
use App\Service\PolicyWizard\PolicyApproverRoles;
use App\Service\PolicyWizard\TopicApproverRoleResolver;
use App\Tests\Support\ResolvedSecurityConfig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/**
 * One answer to "who signs a policy": the roles that decide the document steps, the people the wizard offers, and every
 * role a policy template or the resolver names are roles the application defines. A role nobody can hold promised a
 * sign-off that never existed (HR lead, legal, facilities, procurement, OT lead).
 */
final class PolicyApproverRolesTest extends TestCase
{
    #[Test]
    public function thePoolIsExactlyTheRolesThatReachAPolicyApproverRole(): void
    {
        $config = ResolvedSecurityConfig::security('test');
        /** @var array<string, list<string>|string> $hierarchy */
        $hierarchy = $config['role_hierarchy'];
        $roleHierarchy = new RoleHierarchy(array_map(static fn (array|string $v): array => (array) $v, $hierarchy));

        $reaching = [];
        foreach (RoleNames::RESERVED as $role) {
            if (array_intersect(Document::POLICY_APPROVER_ROLES, $roleHierarchy->getReachableRoleNames([$role])) !== []) {
                $reaching[] = $role;
            }
        }
        sort($reaching);
        $pool = PolicyApproverRoles::POOL;
        sort($pool);

        self::assertSame($reaching, $pool, 'findApproversInTenant offers who could not sign, or leaves out who could');
    }

    #[Test]
    public function everyRoleOfAPolicyTemplateIsDefined(): void
    {
        $undefined = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../../src/Command')->name('Seed*.php') as $file) {
            $class = 'App\\Command\\' . $file->getBasename('.php');
            if (!class_exists($class) || !(new ReflectionClass($class))->hasConstant('TEMPLATES')) {
                continue;
            }
            foreach ((array) constant($class . '::TEMPLATES') as $row) {
                foreach ((array) ($row['approval_chain'] ?? []) as $role) {
                    if (!\in_array($role, RoleNames::RESERVED, true)) {
                        $undefined[] = $class . ' ' . ($row['key'] ?? '?') . ' ' . $role;
                    }
                }
            }
        }

        self::assertSame([], $undefined, 'a template names a role the application does not define');
    }

    #[Test]
    public function everyRoleTheResolverRecommendsIsDefined(): void
    {
        $map = (new ReflectionClass(TopicApproverRoleResolver::class))->getReflectionConstant('TOPIC_ROLE_MAP')?->getValue();
        $undefined = [];
        foreach ((array) $map as $topic => $roles) {
            foreach ((array) $roles as $role) {
                if (!\in_array($role, RoleNames::RESERVED, true)) {
                    $undefined[] = $topic . ' ' . $role;
                }
            }
        }

        self::assertSame([], $undefined);
    }

    #[Test]
    public function cleanKeepsDefinedRolesInOrderAndFallsBackToTheCiso(): void
    {
        self::assertSame(['ROLE_CISO', 'ROLE_TOP_MGMT'], PolicyApproverRoles::clean(['ROLE_HR', 'ROLE_CISO', 'ROLE_LEGAL', 'ROLE_TOP_MGMT', 'ROLE_CISO']));
        self::assertSame(['ROLE_CISO'], PolicyApproverRoles::clean(['ROLE_PROCUREMENT']));
    }
}
