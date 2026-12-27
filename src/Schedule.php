<?php

declare(strict_types=1);

namespace App;

use App\Message\Schedule\CleanupExpiredSessionsMessage;
use App\Message\Schedule\EnforceRetentionMessage;
use App\Message\Schedule\ExecuteScheduledTaskMessage;
use App\Message\Schedule\SyncEuvdFeedMessage;
use App\Repository\ScheduledTaskRepository;
use App\Service\RetentionEnforcementService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Throwable;

/**
 * Main schedule provider for Little ISMS Helper
 *
 * Combines built-in scheduled tasks with database-defined custom tasks
 */
#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    /**
     * Console commands built for periodic runs. They used to be documented as
     * separate crontab lines, which most installations never set up — the
     * scheduler is now the single place, run by one worker or one cron line
     * (docs/user-guide/HOSTING_WORKER.md). Each command scopes tenants itself.
     *
     * @var list<array{0: string, 1: string}> [cron expression, command line]
     */
    public const array COMMAND_TASKS = [
        // New code after a deploy: pending migrations, workflow definitions, upload protection — by themselves.
        ['*/15 * * * *', 'app:update:run'],
        ['*/15 * * * *', 'app:process-timed-workflows'],
        // The one reminder path: urgent hour deadlines every run, the daily
        // digest at each organisation's digest hour (default 07:00).
        ['*/15 * * * *', 'app:send-reminders'],
        ['0 * * * *', 'app:process-scheduled-reports'],
        ['45 0 * * *', 'app:compliance:refresh-fulfillments'],
        ['0 1 * * *', 'app:kpi-snapshot'],
        ['15 1 * * *', 'app:portfolio:capture-snapshot'],
        ['30 1 * * *', 'app:reuse:capture-snapshot'],
        ['0 2 * * *', 'app:backup:create'],
        ['30 2 * * *', 'app:backup:prune'],
        ['45 2 * * *', 'app:audit-log:cleanup --force'],
        // The chain check runs by itself; a break shows as a banner for the administrators (S46).
        ['20 3 * * *', 'app:audit-log:verify'],
        ['0 3 * * *', 'app:four-eyes:cleanup-expired'],
        // Evidence that still (or again) lies in public/uploads/ moves outside the web root.
        ['10 4 * * *', 'app:uploads:protect'],
        // Pre-update database dumps live 7 days (rollback window), then they go (S40).
        ['25 3 * * *', 'app:snapshots:purge'],
        // The database rows of the regulatory approval chains follow their YAML after a deploy (S17).
        ['20 4 * * *', 'app:generate-regulatory-workflows'],
        ['15 3 * * *', 'app:policy-wizard:purge-sandboxes'],
        // Upload files of bulk imports never committed (30 days); committed ones stay as evidence.
        ['35 3 * * *', 'app:import:purge-abandoned'],
        ['15 2 * * 0', 'app:tisax:purge-old-ip-addresses'], // not at 02:00 with the backup (W12)
        ['30 5 * * *', 'app:suggestions:generate'],
        // Evidence statements stay current 13 months; once a month is enough for the one retrieval adapter (roadmap 7).
        ['50 5 1 * *', 'app:evidence:entra-fetch'],
        ['0 7 * * *', 'app:notification:send-digests'],
        // A delivery that failed for a reason that may pass (mail server down, receiver 5xx) is sent again, 4 times at growing intervals.
        ['7-59/15 * * * *', 'app:notification:retry'],
        ['10 5 * * *', 'app:evidence:expire'], // 05:00 is the EUVD feed (W12)
        ['20 5 * * *', 'app:risk:schedule-reviews'], // before the suggestions run at 05:30 (W12)
        // Open policy acknowledgements follow audience and version (late joiners, new versions) before the 07:00 digest.
        ['40 5 * * *', 'app:policy-wizard:send-ack-requests'],
    ];

    public function __construct(
        private CacheInterface $cache,
        private ScheduledTaskRepository $taskRepository,
        private LoggerInterface $logger,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        $schedule = (new SymfonySchedule())
            ->stateful($this->cache) // ensure missed tasks are executed
            ->processOnlyLastMissedRun(true) // ensure only last missed task is run
        ;

        // Built-in scheduled tasks
        $this->addBuiltInTasks($schedule);

        // Database-defined custom tasks
        $this->addDatabaseTasks($schedule);

        return $schedule;
    }

    /**
     * Add built-in scheduled tasks
     */
    private function addBuiltInTasks(SymfonySchedule $schedule): void
    {
        // Cleanup expired sessions daily at 3:00 AM
        $schedule->add(
            RecurringMessage::cron('0 3 * * *', new CleanupExpiredSessionsMessage())
        );

        // Enforce data-retention weekly (Sundays at 4:00 AM) — GDPR Art. 5(1)(e):
        // per-tenant auto_delete policies + audit-log retention (NIS2 floor).
        $schedule->add(
            RecurringMessage::cron(
                sprintf('0 %d * * %d', RetentionEnforcementService::SWEEP_HOUR, RetentionEnforcementService::SWEEP_WEEKDAY),
                new EnforceRetentionMessage(),
            )
        );

        // Sync the ENISA EUVD feed daily at 5:00 AM (NIS2 Art. 12
        // coordinated vulnerability disclosure / EU single entry point).
        $schedule->add(
            RecurringMessage::cron('0 5 * * *', new SyncEuvdFeedMessage())
        );

        foreach (self::COMMAND_TASKS as [$cron, $command]) {
            $schedule->add(RecurringMessage::cron($cron, new RunCommandMessage($command . ' --no-interaction')));
        }

        $this->logger->info('Built-in scheduled tasks loaded', [
            'count' => 3 + count(self::COMMAND_TASKS),
        ]);
    }

    /**
     * Add database-defined custom tasks
     */
    private function addDatabaseTasks(SymfonySchedule $schedule): void
    {
        try {
            // No table listing per build (W12: every schedule build asked the database for all its tables).
            // A missing table or database (installation, upgrade) fails the query below and is caught.
            $tasks = $this->taskRepository->findEnabled();

            foreach ($tasks as $task) {
                $this->logger->debug('Adding database task to schedule', [
                    'task_id' => $task->getId(),
                    'task_name' => $task->getName(),
                    'cron' => $task->getCronExpression(),
                ]);

                $schedule->add(
                    RecurringMessage::cron(
                        $task->getCronExpression(),
                        new ExecuteScheduledTaskMessage($task->getId())
                    )
                );
            }

            $this->logger->info('Database scheduled tasks loaded', [
                'count' => count($tasks),
            ]);
        } catch (Throwable $e) {
            // Don't fail if database is not available (e.g., during installation).
            // \Throwable: an \Error here would otherwise kill the whole schedule
            // provider, including the built-in tasks.
            $this->logger->warning('Failed to load database scheduled tasks', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
