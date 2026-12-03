<?php

declare(strict_types=1);

namespace App\Messenger;

use App\Message\Schedule\ExecuteScheduledTaskMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Scheduler\Messenger\ScheduledStamp;

/**
 * No overlapping runs of one scheduled task (W12). The scheduler fires a task by its cron time whether or not the last
 * run is done: a backup that outlasts the night, a reminder run that takes more than 15 minutes, or a second
 * worker on the same schedule (HOSTING_WORKER.md: "second identical cron line") would run it twice at once. A
 * message that comes from the scheduler (its {@see ScheduledStamp}) takes a non-blocking file lock named after the
 * task; while another process holds it, this run is skipped and logged — the next cron time is the retry.
 *
 * `flock()` on a file in `var/lock`: no extra component, released by the OS when the process ends, so a worker
 * that dies does not leave a task blocked. Messages sent by hand (admin "run now", tests) carry no stamp and are
 * not locked.
 */
final class ScheduledRunLockMiddleware implements MiddlewareInterface
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/lock')]
        private readonly string $lockDir,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->last(ScheduledStamp::class) === null) {
            return $stack->next()->handle($envelope, $stack);
        }
        $name = self::taskName($envelope->getMessage());
        if (!is_dir($this->lockDir) && !@mkdir($this->lockDir, 0775, true) && !is_dir($this->lockDir)) {
            return $stack->next()->handle($envelope, $stack); // no lock directory: run, as before
        }
        $handle = @fopen($this->lockDir . '/' . hash('sha256', $name) . '.lock', 'c');
        if ($handle === false) {
            return $stack->next()->handle($envelope, $stack);
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            $this->logger->warning('Scheduled task skipped: the previous run is still running', ['task' => $name]);

            return $envelope;
        }
        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public static function taskName(object $message): string
    {
        return match (true) {
            $message instanceof RunCommandMessage => 'command:' . $message->input,
            $message instanceof ExecuteScheduledTaskMessage => 'task:' . $message::class . ':' . $message->getTaskId(),
            default => 'message:' . $message::class,
        };
    }
}
