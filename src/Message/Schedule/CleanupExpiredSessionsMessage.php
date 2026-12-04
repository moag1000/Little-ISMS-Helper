<?php

declare(strict_types=1);

namespace App\Message\Schedule;

use DateTimeImmutable;

/**
 * Scheduled message to clean up expired sessions
 *
 * Runs daily at 3:00 AM to remove expired session records
 */
final readonly class CleanupExpiredSessionsMessage
{
    public function __construct(
        private readonly DateTimeImmutable $scheduledAt = new DateTimeImmutable()
    ) {
    }

    public function getScheduledAt(): DateTimeImmutable
    {
        return $this->scheduledAt;
    }
}
