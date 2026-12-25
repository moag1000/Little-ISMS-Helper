<?php

declare(strict_types=1);

namespace App\Tests\Service\Job;

use App\EventSubscriber\ScheduledRunLogSubscriber;
use App\Schedule;
use App\Service\Job\ScheduledRunLog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Messenger\ScheduledStamp;
use Symfony\Component\Scheduler\Trigger\TriggerInterface;

/** The queue-status page shows whether each scheduled command really ran; "never" is its own state, not "ok". */
final class ScheduledRunLogTest extends TestCase
{
    private function stamp(): ScheduledStamp
    {
        return new ScheduledStamp(new MessageContext('default', 'id', $this->createStub(TriggerInterface::class), new \DateTimeImmutable()));
    }

    private function state(ScheduledRunLog $log, string $command): string
    {
        foreach ($log->overview() as $row) {
            if ($row['command'] === $command) {
                return $row['state'];
            }
        }
        self::fail('command not in overview: ' . $command);
    }

    #[Test]
    public function everyScheduledCommandStartsAsNeverRun(): void
    {
        $log = new ScheduledRunLog(new ArrayAdapter());

        self::assertCount(count(Schedule::COMMAND_TASKS), $log->overview());
        self::assertSame(ScheduledRunLog::STATE_NEVER, $this->state($log, 'app:send-reminders'));
    }

    #[Test]
    public function aSchedulerRunIsRecordedOkOrFailed(): void
    {
        $log = new ScheduledRunLog(new ArrayAdapter());
        $subscriber = new ScheduledRunLogSubscriber($log);
        $envelope = new Envelope(new RunCommandMessage('app:send-reminders --no-interaction'), [$this->stamp()]);

        $subscriber->onHandled(new WorkerMessageHandledEvent($envelope, 'scheduler_default'));
        self::assertSame(ScheduledRunLog::STATE_OK, $this->state($log, 'app:send-reminders'));

        $subscriber->onFailed(new WorkerMessageFailedEvent($envelope, 'scheduler_default', new \RuntimeException('boom')));
        self::assertSame(ScheduledRunLog::STATE_FAILED, $this->state($log, 'app:send-reminders'));
    }

    #[Test]
    public function aMessageSentByHandIsNotRecorded(): void
    {
        $log = new ScheduledRunLog(new ArrayAdapter());
        $subscriber = new ScheduledRunLogSubscriber($log);
        $envelope = new Envelope(new RunCommandMessage('app:send-reminders --no-interaction'));

        $subscriber->onHandled(new WorkerMessageHandledEvent($envelope, 'async'));

        self::assertSame(ScheduledRunLog::STATE_NEVER, $this->state($log, 'app:send-reminders'));
    }
}
