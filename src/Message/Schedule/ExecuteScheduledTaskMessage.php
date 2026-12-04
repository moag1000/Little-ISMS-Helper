<?php

declare(strict_types=1);

namespace App\Message\Schedule;

use DateTimeImmutable;

/**
 * Message to execute a database-defined scheduled task
 */
final readonly class ExecuteScheduledTaskMessage
{
    public function __construct(
        private readonly int $taskId,
        private readonly DateTimeImmutable $scheduledAt = new DateTimeImmutable()
    ) {
    }

    public function getTaskId(): int
    {
        return $this->taskId;
    }

    public function getScheduledAt(): DateTimeImmutable
    {
        return $this->scheduledAt;
    }
}
