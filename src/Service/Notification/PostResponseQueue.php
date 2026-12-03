<?php

declare(strict_types=1);

namespace App\Service\Notification;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Messages that must not hold up the answer to the browser (S37b, N5): a webhook
 * call goes out after the response is sent (`kernel.terminate`, see
 * {@see PostResponseQueueSubscriber}). No worker needed — shared hosting works.
 */
final class PostResponseQueue implements ResetInterface
{
    /** @var list<object> */
    private array $messages = [];

    public function push(object $message): void
    {
        $this->messages[] = $message;
    }

    /** @return list<object> */
    public function drain(): array
    {
        $messages = $this->messages;
        $this->messages = [];

        return $messages;
    }

    public function reset(): void
    {
        $this->messages = [];
    }
}
