<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Job\ScheduledRunLog;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Scheduler\Messenger\ScheduledStamp;

/**
 * Writes the outcome of every scheduler-fired console command into {@see ScheduledRunLog} (shown on the
 * queue-status page). Messages sent by hand carry no ScheduledStamp and are not recorded.
 */
final class ScheduledRunLogSubscriber
{
    public function __construct(private readonly ScheduledRunLog $log)
    {
    }

    #[AsEventListener(event: WorkerMessageHandledEvent::class)]
    public function onHandled(WorkerMessageHandledEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if ($message instanceof RunCommandMessage && $event->getEnvelope()->last(ScheduledStamp::class) !== null) {
            $this->log->record($message->input, true);
        }
    }

    #[AsEventListener(event: WorkerMessageFailedEvent::class)]
    public function onFailed(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if ($message instanceof RunCommandMessage && $event->getEnvelope()->last(ScheduledStamp::class) !== null) {
            $this->log->record($message->input, false, $event->getThrowable()->getMessage());
        }
    }
}
