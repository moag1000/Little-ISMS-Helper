<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\Notification\NotificationChannel;
use App\Entity\Notification\NotificationDelivery;
use App\Entity\Notification\NotificationRule;
use App\Message\Notification\DispatchNotificationMessage;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Creates a NotificationDelivery row and dispatches DispatchNotificationMessage
 * for each channel attached to the rule.
 *
 * When Messenger uses the sync transport (default until async queues are
 * configured), the handler executes inline in the same request.
 */
class NotificationDispatcher
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $messageBus,
        private readonly PostResponseQueue $postResponse,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Dispatch notification for every channel attached to the rule.
     *
     * Digest mode: if a channel has `delivery_mode = digest_daily` in its
     * config, the delivery is persisted with status `pending_digest` and the
     * entityState snapshot is stored in `payload`. No Messenger message is
     * dispatched — the `app:notification:send-digests` command collects these
     * rows later and sends ONE batched email per channel.
     *
     * All other channels use the existing immediate-dispatch path unchanged.
     *
     * @param array<string, mixed> $entityState
     * @return NotificationDelivery[]
     */
    public function dispatch(NotificationRule $rule, array $entityState): array
    {
        $deliveries = [];

        foreach ($rule->getChannels() as $channel) {
            // A channel the admin switched off delivers nothing (no delivery row either).
            if (!$channel->isActive()) {
                continue;
            }
            if ($channel->isDigestMode()) {
                $delivery = $this->createDigestDelivery($rule, $channel, $entityState);
            } else {
                $delivery = $this->createDelivery($rule, $channel);
                $message = new DispatchNotificationMessage(
                    ruleId:      (int) $rule->getId(),
                    channelId:   (int) $channel->getId(),
                    entityState: $entityState,
                );
                // A webhook is an HTTP call to somebody else's server: inside a web request it
                // goes out after the answer (S37b, N5); CLI, scheduler and workers send at once.
                if ($channel->getType() === NotificationChannel::TYPE_WEBHOOK && $this->requestStack->getMainRequest() !== null) {
                    $this->postResponse->push($message);
                } else {
                    $this->messageBus->dispatch($message);
                }
            }

            $deliveries[] = $delivery;
        }

        return $deliveries;
    }

    private function createDelivery(NotificationRule $rule, NotificationChannel $channel): NotificationDelivery
    {
        $delivery = new NotificationDelivery();
        $delivery->setTenant($rule->getTenant());
        $delivery->setRule($rule);
        $delivery->setChannel($channel);
        // Status stays at the entity default `pending` — the
        // notification_delivery_lifecycle initial marking.
        $delivery->setAttemptedAt(new DateTimeImmutable());

        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        return $delivery;
    }

    /**
     * Digest mode — persist a delivery that will be batched later.
     *
     * @param array<string, mixed> $entityState
     */
    private function createDigestDelivery(
        NotificationRule    $rule,
        NotificationChannel $channel,
        array               $entityState,
    ): NotificationDelivery {
        $delivery = new NotificationDelivery();
        $delivery->setTenant($rule->getTenant());
        $delivery->setRule($rule);
        $delivery->setChannel($channel);
        $delivery->setAttemptedAt(new DateTimeImmutable());
        $delivery->markQueuedForDigest($entityState);

        $this->entityManager->persist($delivery);
        $this->entityManager->flush();

        return $delivery;
    }
}
