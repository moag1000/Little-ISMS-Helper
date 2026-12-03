<?php

declare(strict_types=1);

namespace App\Tests\Scheduler;

use App\Entity\ScheduledTask;
use App\Repository\ScheduledTaskRepository;
use App\Schedule;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The schedule provider used to call the protected
 * Repository::getEntityManager() — an \Error that escaped catch (Exception)
 * and took the whole provider (built-in tasks included) down.
 */
final class ScheduleProviderTest extends TestCase
{
    private const BUILT_IN_TASKS = 25; // 3 message tasks + 22 Schedule::COMMAND_TASKS

    #[Test]
    public function databaseTasksAreAddedNextToTheBuiltInTasks(): void
    {
        $task = $this->createStub(ScheduledTask::class);
        $task->method('getId')->willReturn(42);
        $task->method('getName')->willReturn('nightly');
        $task->method('getCronExpression')->willReturn('0 3 * * *');

        $repository = $this->createStub(ScheduledTaskRepository::class);
        $repository->method('findEnabled')->willReturn([$task]);

        $schedule = $this->provider($repository)->getSchedule();

        self::assertCount(self::BUILT_IN_TASKS + 1, $schedule->getRecurringMessages());
    }

    #[Test]
    public function missingTableKeepsTheBuiltInTasks(): void
    {
        // No table, no database yet (installation): the query fails and the built-in tasks stay.
        $repository = $this->createStub(ScheduledTaskRepository::class);
        $repository->method('findEnabled')->willThrowException(new \RuntimeException('relation "scheduled_task" does not exist'));

        $schedule = $this->provider($repository)->getSchedule();

        self::assertCount(self::BUILT_IN_TASKS, $schedule->getRecurringMessages());
    }

    #[Test]
    public function brokenTaskDataDoesNotKillTheProvider(): void
    {
        $repository = $this->createStub(ScheduledTaskRepository::class);
        $repository->method('findEnabled')->willThrowException(new \TypeError('corrupt row'));

        $schedule = $this->provider($repository)->getSchedule();

        self::assertCount(self::BUILT_IN_TASKS, $schedule->getRecurringMessages());
    }

    private function provider(ScheduledTaskRepository $repository): Schedule
    {
        return new Schedule($this->createStub(CacheInterface::class), $repository, new NullLogger());
    }
}
