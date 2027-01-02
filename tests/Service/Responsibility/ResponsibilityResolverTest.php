<?php

declare(strict_types=1);

namespace App\Tests\Service\Responsibility;

use App\Entity\Person;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\DeadlineSourceRegistry;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Responsibility\ResponsibilityResolver;
use App\Tests\Stub\PersonaResolverFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResponsibilityResolverTest extends TestCase
{
    private Tenant $tenant;
    private User $owner;
    private User $isb;
    private User $ciso;
    private User $admin;
    private User $inactive;

    protected function setUp(): void
    {
        $this->tenant = new Tenant();
        $this->owner = $this->user('owner', ['ROLE_USER']);
        $this->isb = $this->user('isb', ['ROLE_ISB']);
        $this->ciso = $this->user('ciso', ['ROLE_CISO']);
        $this->admin = $this->user('admin', ['ROLE_ADMIN']);
        $this->inactive = $this->user('gone', ['ROLE_ISB'], active: false);
    }

    #[Test]
    public function aHolderWithAReadOnlyRoleIsJoinedByWhoMayAct(): void
    {
        $auditor = $this->user('auditor', ['ROLE_AUDITOR']);
        $resolver = $this->resolver();

        self::assertSame([$auditor, $this->isb], $resolver->resolve(Responsibility::holders($auditor)->orRoles('ROLE_ISB'), $this->tenant), 'the duty\'s role circle comes with the reviewer');
        self::assertSame([$auditor, $this->admin], $resolver->resolve(Responsibility::holders($auditor), $this->tenant), 'no role named: the admins');
        self::assertSame([$auditor], $resolver->resolve(Responsibility::holders($auditor)->withoutAdminFallback(), $this->tenant), 'only the role may act: no admins in its place');
        self::assertSame([$this->owner], $resolver->resolve(Responsibility::holders($this->owner)->orRoles('ROLE_ISB'), $this->tenant), 'a holder who may act stays alone');
        self::assertSame([$this->owner, $auditor], $resolver->resolve(Responsibility::holders($this->owner, $auditor)->orRoles('ROLE_ISB'), $this->tenant), 'one who may act among the holders is enough');
    }

    #[Test]
    public function holderOnTheRecordWinsOverRoles(): void
    {
        $users = $this->resolver()->resolve(Responsibility::holders($this->owner)->orRoles('ROLE_ISB'), $this->tenant);

        self::assertSame([$this->owner], $users);
    }

    #[Test]
    public function personCountsThroughItsLinkedAccount(): void
    {
        $person = (new Person())->setLinkedUser($this->owner);

        self::assertSame([$this->owner], $this->resolver()->resolve(Responsibility::holders(null, $person), $this->tenant));
    }

    #[Test]
    public function deputyOnlyWhenNoHolderHasAnActiveAccount(): void
    {
        $deputy = (new Person())->setLinkedUser($this->isb);
        $resolver = $this->resolver();

        self::assertSame([$this->owner], $resolver->resolve(
            Responsibility::holders($this->owner)->withDeputies($deputy),
            $this->tenant,
        ));
        self::assertSame([$this->isb], $resolver->resolve(
            Responsibility::holders($this->inactive, new Person())->withDeputies($deputy),
            $this->tenant,
        ));
    }

    #[Test]
    public function aDeputyWithAReadOnlyRoleIsJoinedByWhoMayAct(): void
    {
        $auditor = $this->user('auditor', ['ROLE_AUDITOR']);
        $deputy = (new Person())->setLinkedUser($auditor);

        self::assertSame([$auditor, $this->isb], $this->resolver()->resolve(
            Responsibility::holders($this->inactive)->withDeputies($deputy)->orRoles('ROLE_ISB'),
            $this->tenant,
        ), 'a reviewer as deputy sees the duty, the role circle can act on it');
    }

    #[Test]
    public function roleFallbackUsesHierarchyButNotMereAdminInheritance(): void
    {
        $users = $this->resolver()->resolve(Responsibility::roles('ROLE_ISB', 'ROLE_CISO'), $this->tenant);

        self::assertSame([$this->isb, $this->ciso], $users, 'Admins inherit ISB but are not the ISB.');
    }

    #[Test]
    public function managerRoleIsReachedThroughHierarchy(): void
    {
        $users = $this->resolver()->resolve(Responsibility::roles('ROLE_MANAGER'), $this->tenant);

        self::assertSame([$this->isb, $this->ciso], $users);
    }

    #[Test]
    public function adminsAreTheLastResort(): void
    {
        $resolver = $this->resolver();

        self::assertSame([$this->admin], $resolver->resolve(Responsibility::roles('ROLE_BCM_OFFICER'), $this->tenant));
        self::assertSame([$this->admin], $resolver->resolve(Responsibility::nobody(), $this->tenant));
        // ROLE_DPO is reserved (S36): admins do not inherit it, so they are not asked in its place.
        self::assertSame([], $resolver->resolve(Responsibility::roles('ROLE_DPO'), $this->tenant));
    }

    #[Test]
    public function recordResponsibilityGoesThroughItsSource(): void
    {
        $risk = new Risk();
        $resolver = $this->resolver($this->sourceFor($risk, Responsibility::holders($this->owner)));

        self::assertSame([$this->owner], $resolver->resolve(Responsibility::ofRecord($risk)->orRoles('ROLE_ISB'), $this->tenant));
        self::assertTrue($resolver->isResponsible($this->owner, Responsibility::ofRecord($risk), $this->tenant));
        self::assertFalse($resolver->isResponsible($this->isb, Responsibility::ofRecord($risk), $this->tenant));
    }

    #[Test]
    public function recordWithoutResponsibleFallsBackToOwnRoles(): void
    {
        $risk = new Risk();
        $resolver = $this->resolver($this->sourceFor($risk, Responsibility::nobody()));

        self::assertSame([$this->isb], $resolver->resolve(Responsibility::ofRecord($risk)->orRoles('ROLE_ISB'), $this->tenant));
    }

    #[Test]
    public function accountOfAnotherTenantIsIgnored(): void
    {
        $other = new Tenant();
        $reflection = new \ReflectionProperty(Tenant::class, 'id');
        $reflection->setValue($other, 2);
        $reflection->setValue($this->tenant, 1);
        $foreign = $this->user('foreign', ['ROLE_USER'])->setTenant($other);

        self::assertSame([$this->admin], $this->resolver()->resolve(Responsibility::holders($foreign), $this->tenant));
    }

    #[Test]
    public function accountWithoutTenantIsIgnored(): void
    {
        $reflection = new \ReflectionProperty(Tenant::class, 'id');
        $reflection->setValue($this->tenant, 1);
        $tenantless = $this->user('tenantless', ['ROLE_USER'])->setTenant(null);

        self::assertSame([$this->admin], $this->resolver()->resolve(Responsibility::holders($tenantless), $this->tenant));
    }

    #[Test]
    public function everySourceThatKnowsTheRecordCountsNotTheFirst(): void
    {
        $supplier = new Risk();
        $resolver = $this->resolver(
            $this->sourceFor($supplier, Responsibility::holders($this->owner)->orRoles('ROLE_ISB'), 'assessment'),
            $this->sourceFor($supplier, Responsibility::holders($this->ciso), 'contract_end'),
            $this->sourceFor($supplier, Responsibility::roles('ROLE_ISB'), 'roles_only'),
        );

        $responsible = $resolver->resolve(Responsibility::ofRecord($supplier), $this->tenant);

        // Both holders count; a source that only names a role does not widen an owner step.
        self::assertCount(2, $responsible);
        self::assertContains($this->owner, $responsible);
        self::assertContains($this->ciso, $responsible);
        self::assertNotContains($this->isb, $responsible);
    }

    #[Test]
    public function widerCircleOnlyWhenNobodyHoldsTheFirstRoles(): void
    {
        $resolver = $this->resolver();

        self::assertSame([$this->isb], $resolver->resolve(Responsibility::roles('ROLE_ISB')->thenRoles('ROLE_MANAGER'), $this->tenant));
        $managers = $resolver->resolve(Responsibility::roles('ROLE_RISK_MANAGER')->thenRoles('ROLE_MANAGER'), $this->tenant);
        self::assertContains($this->isb, $managers);
        self::assertContains($this->ciso, $managers);
        self::assertNotContains($this->admin, $managers);
    }

    #[Test]
    public function aDutyOnlyTheRoleMayDischargeNeverFallsToAdmins(): void
    {
        $risk = (new Risk())->setTenant($this->tenant);
        $board = Responsibility::roles('ROLE_TOP_MGMT')->withoutAdminFallback();

        self::assertSame([], $this->resolver()->resolve($board, $this->tenant));
        self::assertSame([], $this->resolver($this->sourceFor($risk, $board))->responsibleFor($risk));
        // Naming a reserved role is enough, withoutAdminFallback() is implied (S36).
        self::assertSame([], $this->resolver()->resolve(Responsibility::roles('ROLE_TOP_MGMT'), $this->tenant));
        self::assertSame([], $this->resolver()->resolve(Responsibility::holders()->orRoles('ROLE_DPO'), $this->tenant));
        self::assertSame([$this->admin], $this->resolver()->resolve(Responsibility::roles('ROLE_BCM_OFFICER')->thenRoles('ROLE_RISK_MANAGER'), $this->tenant));
    }

    #[Test]
    public function aRecordNoSourceKnowsOrWithoutOrganisationHasNobodyResponsible(): void
    {
        $risk = (new Risk())->setTenant($this->tenant);
        $known = $this->resolver($this->sourceFor($risk, Responsibility::holders($this->owner)));

        self::assertSame([$this->owner], $known->responsibleFor($risk));
        // No source knows this record: nobody, not an admin fallback.
        self::assertSame([], $known->responsibleFor((new Risk())->setTenant($this->tenant)));
        self::assertSame([], $known->recipientsFor((new Risk())->setTenant($this->tenant)));
        // A known record without organisation (cannot scope the lookup) has nobody either.
        $orphan = new Risk();
        $orphanResolver = $this->resolver($this->sourceFor($orphan, Responsibility::holders($this->owner)));
        self::assertSame([], $orphanResolver->responsibleFor($orphan));
        self::assertSame([], $orphanResolver->recipientsFor($orphan));
    }

    #[Test]
    public function recipientsAreTheResponsiblePlusWhoIsKeptInformedWithoutDuplicates(): void
    {
        $risk = (new Risk())->setTenant($this->tenant);
        $responsibility = Responsibility::holders($this->owner)->alsoInform($this->owner, $this->ciso, 'ROLE_ISB');
        $resolver = $this->resolver($this->sourceFor($risk, $responsibility));

        $recipients = $resolver->recipientsFor($risk);

        self::assertCount(3, $recipients);
        self::assertContains($this->owner, $recipients);
        self::assertContains($this->ciso, $recipients);
        self::assertContains($this->isb, $recipients);
    }

    #[Test]
    public function isResponsibleForSaysNoToAnybodyElse(): void
    {
        $risk = (new Risk())->setTenant($this->tenant);
        $resolver = $this->resolver($this->sourceFor($risk, Responsibility::holders($this->owner)));

        self::assertTrue($resolver->isResponsibleFor($this->owner, $risk));
        self::assertFalse($resolver->isResponsibleFor($this->isb, $risk));
        self::assertFalse($resolver->isResponsibleFor($this->admin, $risk));
    }

    #[Test]
    public function byRecordMeansNamedOnTheRecordNotAnyFallback(): void
    {
        $risk = (new Risk())->setTenant($this->tenant);
        $resolver = $this->resolver($this->sourceFor($risk, Responsibility::holders($this->owner)->orRoles('ROLE_ISB')));

        self::assertTrue($resolver->isResponsibleByRecord($this->owner, $risk));
        self::assertFalse($resolver->isResponsibleByRecord($this->isb, $risk));
        // A record no source knows, or without organisation, has nobody "by record".
        self::assertFalse($resolver->isResponsibleByRecord($this->owner, (new Risk())->setTenant($this->tenant)));
        $orphan = new Risk();
        self::assertFalse($this->resolver($this->sourceFor($orphan, Responsibility::holders($this->owner)))->isResponsibleByRecord($this->owner, $orphan));
    }

    #[Test]
    public function usersHoldingLeavesOutAdminsWhoOnlyInheritTheRole(): void
    {
        $resolver = $this->resolver();

        self::assertSame([$this->isb], $resolver->usersHolding($this->tenant, 'ROLE_ISB'));
        self::assertContains($this->admin, $resolver->usersReaching($this->tenant, 'ROLE_ISB'));
        self::assertContains($this->admin, $resolver->usersHolding($this->tenant, 'ROLE_ADMIN'));
    }

    private function resolver(?DeadlineSource ...$sources): ResponsibilityResolver
    {
        $repository = $this->createStub(UserRepository::class);
        $repository->method('findActiveByTenant')->willReturn([$this->owner, $this->isb, $this->ciso, $this->admin]);

        return new ResponsibilityResolver(
            $repository,
            PersonaResolverFactory::create(),
            new DeadlineSourceRegistry(array_values(array_filter($sources))),
        );
    }

    /** @param list<string> $roles */
    private function user(string $name, array $roles, bool $active = true): User
    {
        $user = new User();
        $user->setEmail($name . '@example.test');
        $user->setRoles($roles);
        $user->setIsActive($active);
        $user->setTenant($this->tenant);

        return $user;
    }

    private function sourceFor(object $record, Responsibility $responsibility, string $slug = 'test'): DeadlineSource
    {
        return new class ($record, $responsibility, $slug) implements DeadlineSource {
            public function __construct(private object $record, private Responsibility $responsibility, private string $slug)
            {
            }
            public function slug(): string
            {
                return $this->slug;
            }
            public function label(): string
            {
                return 'Test';
            }
            public function requiredModule(): ?string
            {
                return null;
            }
            public function findOpen(Tenant $tenant): iterable
            {
                return [$this->record];
            }
            public function dueDateOf(object $item): ?\DateTimeInterface
            {
                return null;
            }
            public function titleOf(object $item): string
            {
                return 'Test';
            }
            public function isCompleted(object $item): bool
            {
                return false;
            }
            public function refId(object $item): int
            {
                return 1;
            }
            public function supports(object $item): bool
            {
                return $item === $this->record;
            }
            public function responsibleOf(object $item): Responsibility
            {
                return $this->responsibility;
            }
            public function linkOf(object $item): ?RecordLink
            {
                return null;
            }
            public function profile(): DeadlineProfile
            {
                return new DeadlineProfile('test');
            }
        };
    }
}
