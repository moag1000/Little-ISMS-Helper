<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Notification\PostResponseQueue;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;

/** Sends what {@see PostResponseQueue} holds once the response has left (S37b, N5). */
final class PostResponseQueueSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PostResponseQueue $queue,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => ['onTerminate', -100]];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        foreach ($this->queue->drain() as $message) {
            try {
                $this->messageBus->dispatch($message);
            } catch (\Throwable $e) {
                // The delivery row stays "pending"; the request itself is long answered.
                $this->logger->error('Post-response message failed', ['message' => $message::class, 'error' => $e->getMessage()]);
            }
        }
    }
}
