<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Service\AuditLogger;
use App\Service\PolicyWizard\ApprovalKickoffService;
use App\Service\PolicyWizard\WizardStepKeys;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A bulk run submits each new policy for review in the one document lifecycle.
 */
#[AllowMockObjectsWithoutExpectations]
final class ApprovalKickoffServiceTest extends TestCase
{
    private LifecycleTransitionInterface&MockObject $lifecycle;
    private AuditLogger&MockObject $auditLogger;
    private ApprovalKickoffService $service;

    protected function setUp(): void
    {
        $this->lifecycle = $this->createMock(LifecycleTransitionInterface::class);
        $this->auditLogger = $this->createMock(AuditLogger::class);
        $this->service = new ApprovalKickoffService($this->auditLogger, $this->lifecycle);
    }

    #[Test]
    public function submitsADraftForReviewAndWritesTheAuditEntry(): void
    {
        $document = $this->document(101, WizardStepKeys::MODE_FULL);
        $user = $this->createStub(User::class);

        $this->lifecycle->expects(self::once())->method('transition')
            ->with($document, 'document_lifecycle', 'submit_for_review', $user);
        $this->auditLogger->expects(self::once())->method('logCustom');

        self::assertTrue($this->service->kickoff($document, $user));
    }

    #[Test]
    public function aSandboxOrTargetedRunSubmitsNothing(): void
    {
        $this->lifecycle->expects(self::never())->method('transition');
        $this->auditLogger->expects(self::never())->method('logCustom');

        foreach ([WizardStepKeys::MODE_SANDBOX, WizardStepKeys::MODE_TARGETED] as $mode) {
            self::assertFalse($this->service->kickoff($this->document(102, $mode), $this->createStub(User::class)));
        }
    }

    #[Test]
    public function aPolicyBeyondDraftIsLeftAlone(): void
    {
        $document = $this->document(103, WizardStepKeys::MODE_FULL);
        (new \ReflectionProperty(Document::class, 'status'))->setValue($document, 'approved');
        $this->lifecycle->expects(self::never())->method('transition');

        self::assertFalse($this->service->kickoff($document, $this->createStub(User::class)));
    }

    #[Test]
    public function aRefusedTransitionIsNotAuditedAndDoesNotStopTheRun(): void
    {
        $this->lifecycle->method('transition')->willThrowException(new \RuntimeException('refused'));
        $this->auditLogger->expects(self::never())->method('logCustom');

        self::assertFalse($this->service->kickoff($this->document(104, WizardStepKeys::MODE_FULL), $this->createStub(User::class)));
    }

    private function document(int $id, string $mode): Document
    {
        $run = new WizardRun();
        $run->setMode($mode);
        $document = new Document();
        $document->setGeneratedFromWizardRun($run);
        (new \ReflectionProperty(Document::class, 'id'))->setValue($document, $id);

        return $document;
    }
}
