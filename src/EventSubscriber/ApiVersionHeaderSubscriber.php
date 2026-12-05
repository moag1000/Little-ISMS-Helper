<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * REST side of parallel editing: a single record read from /api carries its version as
 * `ETag: "<n>"` (a save answers with the new one); PUT/PATCH with `If-Match: "<n>"` is refused with 409 when it is stale
 * (App\State\TenantAwareStateProcessor).
 */
final class ApiVersionHeaderSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        // Sub-requests count: the MCP gateway reads the version from its /api sub-requests.
        if (!str_starts_with($request->getPathInfo(), '/api') || $request->isMethod('DELETE')) {
            return;
        }
        $data = $request->attributes->get('data');
        if (is_object($data) && method_exists($data, 'getLockVersion') && $event->getResponse()->isSuccessful()) {
            $event->getResponse()->headers->set('ETag', '"' . (int) $data->getLockVersion() . '"');
        }
    }
}
