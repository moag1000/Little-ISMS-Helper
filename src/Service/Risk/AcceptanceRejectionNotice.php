<?php

declare(strict_types=1);

namespace App\Service\Risk;

use App\Entity\AuditLog;
use App\Entity\Risk;

/**
 * Whether the latest decision on a risk's acceptance request was a rejection, and why. The risk page shows it to the
 * person who asked, until a new request, an approval or an acceptance follows. The reason is read from the audit log
 * that already holds it (written by RiskAcceptanceWorkflowService::rejectAcceptance), not stored a second time.
 */
final class AcceptanceRejectionNotice
{
    private const array DECISIONS = ['risk_acceptance_requested', 'risk_acceptance_approved', 'risk_acceptance', 'risk_acceptance_rejected'];

    /**
     * The notice for the risk page: only while there is no pending request and no standing acceptance.
     *
     * @param iterable<AuditLog> $logsNewestFirst
     *
     * @return array{reason: string, by: string, at: \DateTimeImmutable}|null
     */
    public static function forRisk(Risk $risk, iterable $logsNewestFirst): ?array
    {
        return $risk->getAcceptanceJustification() === null && !$risk->isFormallyAccepted()
            ? self::fromAuditLogs($logsNewestFirst) : null;
    }

    /**
     * @param iterable<AuditLog> $logsNewestFirst the risk's audit entries, newest first
     *
     * @return array{reason: string, by: string, at: \DateTimeImmutable}|null
     */
    public static function fromAuditLogs(iterable $logsNewestFirst): ?array
    {
        foreach ($logsNewestFirst as $log) {
            if (!\in_array($log->getAction(), self::DECISIONS, true)) {
                continue;
            }
            if ($log->getAction() !== 'risk_acceptance_rejected') {
                return null;
            }
            $values = $log->getNewValuesArray() ?? [];
            $at = $log->getCreatedAt();
            if ($at === null) {
                return null;
            }

            return [
                'reason' => (string) ($values['reason'] ?? ''),
                'by' => (string) ($values['rejected_by'] ?? ''),
                'at' => $at,
            ];
        }

        return null;
    }
}
