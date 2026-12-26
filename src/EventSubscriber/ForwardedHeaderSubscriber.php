<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Http\ForwardedHeaderMonitor;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Feeds {@see ForwardedHeaderMonitor}; keeps a failing cache from breaking a request. */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 5)]
final class ForwardedHeaderSubscriber
{
    public function __construct(private readonly ForwardedHeaderMonitor $monitor)
    {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        try {
            $this->monitor->observe($event->getRequest());
        } catch (\Throwable) {
            // diagnostics only
        }
    }
}
