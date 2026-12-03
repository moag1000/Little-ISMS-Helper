<?php

declare(strict_types=1);

namespace App\Service\Perf;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Remembers the result of a read for the rest of the request (or worker message) — no cache between requests.
 *
 * For the same question asked many times by loops over frameworks, wizards or records ("which controls apply to
 * this organisation?"). Safe by construction: every flush forgets everything, and the container resets it after
 * each request / message, so a value never outlives the state it was read from.
 */
// priority above the default: the memo is empty before other postFlush listeners (recomputations) read through it
#[AsDoctrineListener(event: Events::postFlush, priority: 100)]
final class RequestMemo implements ResetInterface
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @template T
     * @param callable(): T $read
     * @return T
     */
    public function remember(string $key, callable $read): mixed
    {
        if (!\array_key_exists($key, $this->values)) {
            $this->values[$key] = $read();
        }

        return $this->values[$key];
    }

    public function postFlush(): void
    {
        $this->values = [];
    }

    #[\Override]
    public function reset(): void
    {
        $this->values = [];
    }
}
