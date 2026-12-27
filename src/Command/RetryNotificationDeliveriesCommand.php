<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Notification\NotificationRetrier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sends notification deliveries again that failed for a reason that may pass. Runs by itself from
 * the scheduler every 15 minutes; waiting times and the end after the last attempt are in
 * {@see \App\Entity\Notification\NotificationDelivery::BACKOFF_MINUTES}.
 */
#[AsCommand(
    name: 'app:notification:retry',
    description: 'Send notification deliveries again that failed temporarily (mail server down, receiver unavailable)',
)]
final class RetryNotificationDeliveriesCommand
{
    public function __construct(private readonly NotificationRetrier $retrier)
    {
    }

    public function __invoke(?SymfonyStyle $symfonyStyle = null): int
    {
        $result = $this->retrier->run();
        $symfonyStyle?->success(sprintf(
            'Repeated deliveries: %d sent, %d failed for good, %d still waiting.',
            $result['sent'],
            $result['failed'],
            $result['waiting'],
        ));

        return Command::SUCCESS;
    }
}
