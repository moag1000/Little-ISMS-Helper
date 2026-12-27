<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle\EventListener;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Lifecycle\EventListener\WorkflowAutoProgressionBridge;
use App\Lifecycle\Exception\TransitionAccessDeniedException;
use App\Lifecycle\InvalidTransitionException;
use App\Lifecycle\LifecycleTransitionInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for WorkflowAutoProgressionBridge: an approved chain (chain type = the stored
 * short type "Document") applies the configured lifecycle transitions in postFlush, acting as
 * the approver of the chain's last step.
 */
final class WorkflowAutoProgressionBridgeTest extends TestCase
{
    private ?Tenant $tenant = null;

    #[Test]
    public function skipsNonWorkflowInstanceEntities(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs(new \stdClass(), $this->em(null, ['status' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function skipsPendingWorkflowInstance(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $instance = $this->makeInstance('pending', 'Document', 42);
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em(null, ['status' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function skipsApprovedInstanceOfAnUnmappedType(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $instance = $this->makeInstance('approved', 'Risk', 1);
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em(null, ['status' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function appliesTheConfiguredTransitionsAsTheLastApproverAfterTheFlush(): void
    {
        $approver = $this->approver();
        $instance = $this->makeInstance('approved', 'Document', 7, $approver);
        $parent = $this->parentOf($this->tenant());

        $calls = [];
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::exactly(2))->method('transition')->willReturnCallback(
            static function (object $e, string $wf, string $tr, ?User $user, ?string $reason) use (&$calls, $parent): void {
                self::assertSame($parent, $e);
                $calls[] = [$wf, $tr, $user, $reason];
            },
        );

        $em = $this->em($parent, ['status' => ['pending', 'approved']], $approver);
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $em));
        self::assertSame([], $calls, 'nothing inside the running flush (pitfall 1b)');

        $bridge->postFlush($this->flushEvent());

        self::assertSame(['document_lifecycle', 'submit_for_review', $approver], [$calls[0][0], $calls[0][1], $calls[0][2]]);
        self::assertSame('approve', $calls[1][1]);
        self::assertStringContainsString('WorkflowInstance', (string) $calls[1][3]);

        $bridge->postFlush($this->flushEvent());
        self::assertCount(2, $calls, 'the queue is drained once');
    }

    #[Test]
    public function aLaterSaveOfTheFinishedChainDoesNotReapprove(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $instance = $this->makeInstance('approved', 'Document', 7, $this->approver());
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf($this->tenant()), ['completedAt' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function aStepTheRecordIsNotAtIsPassedOver(): void
    {
        $approver = $this->approver();
        $instance = $this->makeInstance('approved', 'Document', 7, $approver);

        $calls = [];
        $lifecycle = $this->createStub(LifecycleTransitionInterface::class);
        $lifecycle->method('transition')->willReturnCallback(
            static function (object $e, string $wf, string $tr) use (&$calls): void {
                $calls[] = $tr;
                if ($tr === 'submit_for_review') {
                    throw new InvalidTransitionException('already in review', Document::class, 'in_review', 'in_review');
                }
            },
        );

        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf($this->tenant()), ['status' => []], $approver)));
        $bridge->postFlush($this->flushEvent());

        self::assertSame(['submit_for_review', 'approve'], $calls);
    }

    #[Test]
    public function anApproverWithoutTheRightLeavesTheRecordForAPerson(): void
    {
        $approver = $this->approver();
        $instance = $this->makeInstance('approved', 'Document', 7, $approver);

        $calls = [];
        $lifecycle = $this->createStub(LifecycleTransitionInterface::class);
        $lifecycle->method('transition')->willReturnCallback(
            static function (object $e, string $wf, string $tr) use (&$calls): void {
                $calls[] = $tr;
                throw new TransitionAccessDeniedException('document_lifecycle', 'submit_for_review', ['ROLE_CISO']);
            },
        );
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('notice')->with(self::stringContains('left for a person'));

        $bridge = new WorkflowAutoProgressionBridge($lifecycle, $this->bridges(), $logger);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf($this->tenant()), ['status' => []], $approver)));
        $bridge->postFlush($this->flushEvent());

        self::assertSame(['submit_for_review'], $calls, 'stops at the first refused step');
    }

    #[Test]
    public function withoutAnApproverInTheHistoryNothingMoves(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $instance = $this->makeInstance('approved', 'Document', 7);
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf($this->tenant()), ['status' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    /** S38: a chain never moves another organisation's record, whatever id it carries. */
    #[Test]
    public function skipsParentOfAnotherOrganisation(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $approver = $this->approver();
        $instance = $this->makeInstance('approved', 'Document', 5, $approver);
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf(new Tenant()), ['status' => []], $approver)));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function skipsWhenTheRecordIsGone(): void
    {
        $lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $lifecycle->expects(self::never())->method('transition');

        $instance = $this->makeInstance('approved', 'Document', 99, $this->approver());
        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em(null, ['status' => []])));
        $bridge->postFlush($this->flushEvent());
    }

    #[Test]
    public function swallowsOtherExceptionsFromTheFacade(): void
    {
        $approver = $this->approver();
        $instance = $this->makeInstance('approved', 'Document', 1, $approver);

        $lifecycle = $this->createStub(LifecycleTransitionInterface::class);
        $lifecycle->method('transition')->willThrowException(new \RuntimeException('Lifecycle error'));
        $this->expectNotToPerformAssertions();

        $bridge = $this->makeBridge($lifecycle);
        $bridge->postUpdate(new PostUpdateEventArgs($instance, $this->em($this->parentOf($this->tenant()), ['status' => []], $approver)));
        $bridge->postFlush($this->flushEvent());
    }

    /** A bridge keyed by a class name or an unknown type could never fire: it fails when built. */
    #[Test]
    public function aKeyThatNoChainStoresIsRefused(): void
    {
        foreach (['App\\Entity\\Document', 'document', 'Nope'] as $key) {
            try {
                new WorkflowAutoProgressionBridge(
                    $this->createStub(LifecycleTransitionInterface::class),
                    [$key => ['workflow' => 'document_lifecycle', 'transitions' => ['approve']]],
                );
                self::fail(sprintf('key "%s" must be refused', $key));
            } catch (\InvalidArgumentException) {
                self::assertTrue(true); // refused as required
            }
        }
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /** @return array<string, array{workflow: string, transitions: list<string>}> */
    private function bridges(): array
    {
        return ['Document' => ['workflow' => 'document_lifecycle', 'transitions' => ['submit_for_review', 'approve']]];
    }

    private function makeBridge(LifecycleTransitionInterface $lifecycle): WorkflowAutoProgressionBridge
    {
        return new WorkflowAutoProgressionBridge($lifecycle, $this->bridges());
    }

    private function makeInstance(string $status, string $entityType, int $entityId, ?User $approver = null): WorkflowInstance
    {
        $instance = new WorkflowInstance();
        $instance->setStatus($status);
        $instance->setEntityType($entityType);
        $instance->setEntityId($entityId);
        $instance->setTenant($this->tenant());
        if ($approver !== null) {
            $instance->addApprovalHistoryEntry(['action' => 'approved', 'approver_id' => 15]);
        }

        return $instance;
    }

    private function tenant(): Tenant
    {
        return $this->tenant ??= new Tenant();
    }

    private function approver(): User
    {
        $user = new User();
        $user->setTenant($this->tenant());

        return $user;
    }

    private function parentOf(Tenant $tenant): Document
    {
        $parent = $this->createStub(Document::class);
        $parent->method('getTenant')->willReturn($tenant);

        return $parent;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function em(?object $record, array $changes, ?User $approver = null): EntityManagerInterface
    {
        $uow = $this->createStub(UnitOfWork::class);
        $uow->method('getEntityChangeSet')->willReturn($changes);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('find')->willReturnCallback(static fn (string $class): ?object => $class === User::class ? $approver : $record);

        return $em;
    }

    private function flushEvent(): PostFlushEventArgs
    {
        return new PostFlushEventArgs($this->createStub(EntityManagerInterface::class));
    }
}
