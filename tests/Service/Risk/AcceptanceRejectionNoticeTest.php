<?php

declare(strict_types=1);

namespace App\Tests\Service\Risk;

use App\Entity\AuditLog;
use App\Service\Risk\AcceptanceRejectionNotice;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AcceptanceRejectionNoticeTest extends TestCase
{
    private function log(string $action, ?array $values = null): AuditLog
    {
        return (new AuditLog())->setAction($action)->setCreatedAt(new \DateTimeImmutable('2026-12-01'))
            ->setNewValues($values !== null ? json_encode($values, \JSON_THROW_ON_ERROR) : null);
    }

    #[Test]
    public function aRejectionIsShownWithItsReasonWhenItIsTheLatestDecision(): void
    {
        $notice = AcceptanceRejectionNotice::fromAuditLogs([
            $this->log('risk_updated'),
            $this->log('risk_acceptance_rejected', ['reason' => 'Maßnahme fehlt', 'rejected_by' => 'Lena']),
            $this->log('risk_acceptance_requested'),
        ]);

        self::assertNotNull($notice);
        self::assertSame('Maßnahme fehlt', $notice['reason']);
        self::assertSame('Lena', $notice['by']);
    }

    #[Test]
    public function aNewerRequestOrApprovalEndsTheNotice(): void
    {
        $rejected = $this->log('risk_acceptance_rejected', ['reason' => 'x']);

        self::assertNull(AcceptanceRejectionNotice::fromAuditLogs([$this->log('risk_acceptance_requested'), $rejected]));
        self::assertNull(AcceptanceRejectionNotice::fromAuditLogs([$this->log('risk_acceptance_approved'), $rejected]));
        self::assertNull(AcceptanceRejectionNotice::fromAuditLogs([]));
    }
}
