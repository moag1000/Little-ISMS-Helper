<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\Notification\NotificationChannel;
use App\Entity\Notification\NotificationDelivery;
use App\Repository\Notification\NotificationDeliveryRepository;
use App\Service\Notification\Channel\EmailChannel;
use App\Service\Notification\Channel\WebhookChannel;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Sends deliveries again that failed for a reason that may pass (mail server down, receiver
 * answered 5xx or timed out). A delivery waits in `retrying` with the snapshot it needs; each run
 * of `app:notification:retry` takes those whose waiting time (NotificationDelivery::BACKOFF_MINUTES)
 * is over. The last failed attempt ends as `failed`, success as `sent`; the snapshot goes in both
 * cases, so no record data stays in the delivery row.
 */
final class NotificationRetrier
{
    public function __construct(
        private readonly NotificationDeliveryRepository $deliveries,
        private readonly EmailChannel $emailChannel,
        private readonly WebhookChannel $webhookChannel,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{sent: int, failed: int, waiting: int}
     */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $result = ['sent' => 0, 'failed' => 0, 'waiting' => 0];

        foreach ($this->deliveries->findRetrying() as $delivery) {
            $due = $delivery->nextAttemptAt();
            if ($due === null || $due > $now) {
                ++$result['waiting'];
                continue;
            }
            $this->retry($delivery);
            $outcome = $delivery->getStatus() === NotificationDelivery::STATUS_SENT ? 'sent'
                : ($delivery->getStatus() === NotificationDelivery::STATUS_RETRYING ? 'waiting' : 'failed');
            ++$result[$outcome];
            $this->entityManager->flush();
        }

        return $result;
    }

    private function retry(NotificationDelivery $delivery): void
    {
        $rule = $delivery->getRule();
        $channel = $delivery->getChannel();
        $state = $delivery->getPayload();
        if ($rule === null || $channel === null || $state === null) {
            $delivery->setPayload(null);
            $delivery->markFailed('Nothing left to deliver again.');

            return;
        }
        // Switched off while it waited: deliver nothing.
        if (!$channel->isActive() || !$rule->isActive()) {
            $delivery->setPayload(null);
            $delivery->markFailed('Channel or rule deactivated before the repeated delivery.');

            return;
        }

        match ($channel->getType()) {
            NotificationChannel::TYPE_EMAIL => $this->emailChannel->deliver($rule, $channel, $delivery, $state),
            NotificationChannel::TYPE_WEBHOOK => $this->webhookChannel->deliver($rule, $channel, $delivery, $state),
            default => $delivery->markFailed(sprintf('Channel type %s is not repeated.', $channel->getType())),
        };

        if ($delivery->getStatus() !== NotificationDelivery::STATUS_RETRYING) {
            $delivery->setPayload(null);
        }
    }
}
