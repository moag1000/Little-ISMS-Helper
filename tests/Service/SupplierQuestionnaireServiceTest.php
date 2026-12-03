<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Supplier;
use App\Entity\SupplierQuestionnaire;
use App\Entity\Tenant;
use App\Service\AuditLogger;
use App\Service\SupplierQuestionnaireService;
use App\Tests\Lifecycle\Support\YamlWorkflowLifecycle;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * F23 — outbound questionnaire lifecycle (DB-free, mocked EM + audit logger).
 */
#[AllowMockObjectsWithoutExpectations]
final class SupplierQuestionnaireServiceTest extends TestCase
{
    private YamlWorkflowLifecycle $lifecycle;

    private function service(): SupplierQuestionnaireService
    {
        return new SupplierQuestionnaireService(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(AuditLogger::class),
            $this->lifecycle = new YamlWorkflowLifecycle(),
        );
    }

    #[Test]
    public function createAndSendMintsTokenAndMarksSent(): void
    {
        ['questionnaire' => $q, 'token' => $token] = $this->service()->createAndSend(
            new Tenant(),
            (new Supplier())->setName('ACME'),
            'DORA due diligence',
            [['id' => 'iso27001', 'text' => 'Certified?']],
        );

        self::assertSame(SupplierQuestionnaire::STATUS_SENT, $q->getStatus());
        self::assertSame(64, strlen($token)); // 32 bytes hex
        self::assertTrue($q->matchesPublicToken($token), 'the questionnaire keeps the hash of the token it handed out');
        self::assertFalse($q->matchesPublicToken(hash('sha256', $token)), 'the stored hash is not a working token');
        self::assertNotNull($q->getSentAt());
        self::assertSame('DORA due diligence', $q->getTitle());
        self::assertSame(['send'], $this->lifecycle->appliedTransitions());
    }

    #[Test]
    public function submitResponseRecordsAnswersAndCompletes(): void
    {
        $q = (new SupplierQuestionnaire())
            ->setStatus(SupplierQuestionnaire::STATUS_SENT)
            ->setSentAt(new \DateTimeImmutable('-1 day'))
            ->setQuestions([['id' => 'iso27001', 'text' => 'Certified?'], ['id' => 'bcm', 'text' => 'BCM?']]);

        $accepted = $this->service()->submitResponse($q, ['iso27001' => 'Yes, scope X', 'bogus' => 'ignored', 'bcm' => 'Tested annually']);

        self::assertTrue($accepted);
        self::assertSame(SupplierQuestionnaire::STATUS_COMPLETED, $q->getStatus());
        self::assertSame(['iso27001' => 'Yes, scope X', 'bcm' => 'Tested annually'], $q->getAnswers());
        self::assertArrayNotHasKey('bogus', $q->getAnswers(), 'unknown question ids must be dropped');
        self::assertNotNull($q->getCompletedAt());
        self::assertSame(['complete'], $this->lifecycle->appliedTransitions());
    }

    #[Test]
    public function submitResponseRejectedWhenNotOpen(): void
    {
        $q = (new SupplierQuestionnaire())->setStatus(SupplierQuestionnaire::STATUS_COMPLETED);

        self::assertFalse($this->service()->submitResponse($q, ['x' => 'y']));
    }

    #[Test]
    public function nestedAnswerFieldsAreSkippedNotCastToArray(): void
    {
        $q = (new SupplierQuestionnaire())
            ->setStatus(SupplierQuestionnaire::STATUS_SENT)
            ->setSentAt(new \DateTimeImmutable('-1 day'))
            ->setQuestions([['id' => 'iso27001', 'text' => 'Certified?'], ['id' => 'bcm', 'text' => 'BCM?']]);

        self::assertTrue($this->service()->submitResponse($q, ['iso27001' => ['a', 'b'], 'bcm' => 'Tested']));
        self::assertSame(['bcm' => 'Tested'], $q->getAnswers());
    }

    #[Test]
    public function publicLinkClosesAfterTheResponseWindow(): void
    {
        $q = (new SupplierQuestionnaire())->setStatus(SupplierQuestionnaire::STATUS_SENT);
        self::assertFalse($q->isOpenForResponse(), 'never sent → no open link');

        $q->setSentAt(new \DateTimeImmutable('-' . (SupplierQuestionnaire::RESPONSE_WINDOW_DAYS + 1) . ' days'));
        self::assertFalse($q->isOpenForResponse());
        self::assertFalse($this->service()->submitResponse($q, ['x' => 'y']));

        $q->setSentAt(new \DateTimeImmutable('-' . (SupplierQuestionnaire::RESPONSE_WINDOW_DAYS - 1) . ' days'));
        self::assertTrue($q->isOpenForResponse());
    }
}
