<?php

declare(strict_types=1);

namespace App\Service\Job;

use App\Schedule;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The proof that a scheduled command really ran: the last outcome of every entry in {@see Schedule::COMMAND_TASKS},
 * written by {@see \App\EventSubscriber\ScheduledRunLogSubscriber} when the worker finishes (or fails) the message.
 * Successful runs leave no log line, so without this the page can only say "a worker is alive", not "the
 * reminders went out". Kept in the application cache: one small item per command, no table, no migration.
 */
final class ScheduledRunLog
{
    public const string STATE_OK = 'ok';
    public const string STATE_FAILED = 'failed';
    public const string STATE_NEVER = 'never';

    private const int ERROR_LENGTH = 300;
    private const string SUFFIX = ' --no-interaction';

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function record(string $commandLine, bool $ok, ?string $error = null): void
    {
        $command = self::commandOf($commandLine);
        $entry = ['at' => time(), 'ok' => $ok, 'error' => $error !== null ? mb_substr($error, 0, self::ERROR_LENGTH) : null];
        $this->cache->save($this->cache->getItem(self::key($command))->set($entry));
    }

    /**
     * @return list<array{cron: string, command: string, state: string, at: ?\DateTimeImmutable, error: ?string}>
     */
    public function overview(): array
    {
        $rows = [];
        foreach (Schedule::COMMAND_TASKS as [$cron, $line]) {
            $command = self::commandOf($line);
            $item = $this->cache->getItem(self::key($command));
            /** @var array{at?: int, ok?: bool, error?: ?string} $entry */
            $entry = $item->isHit() ? $item->get() : [];
            $rows[] = [
                'cron' => $cron,
                'command' => $command,
                'state' => $entry === [] ? self::STATE_NEVER : (($entry['ok'] ?? false) ? self::STATE_OK : self::STATE_FAILED),
                'at' => isset($entry['at']) ? (new \DateTimeImmutable())->setTimestamp($entry['at']) : null,
                'error' => $entry['error'] ?? null,
            ];
        }

        return $rows;
    }

    public static function commandOf(string $commandLine): string
    {
        return str_ends_with($commandLine, self::SUFFIX) ? substr($commandLine, 0, -strlen(self::SUFFIX)) : $commandLine;
    }

    private static function key(string $command): string
    {
        return 'scheduled_run.' . hash('xxh3', $command);
    }
}
