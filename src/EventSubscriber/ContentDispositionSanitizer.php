<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * S37a / N8: the file name of a download is built from record text in many places (incident number, policy title,
 * framework code). A name with a quote, semicolon or path separator breaks the header's quoting or names a path
 * ("INC-1"; filename="x.html"). One place instead of one fix per export: a response whose Content-Disposition
 * was written by hand (`attachment; filename="…"`) is rebuilt with {@see HeaderUtils::makeDisposition()} from a
 * name without quote, semicolon, separator and control characters, with an ASCII fallback. A header that
 * already carries `filename*=` came from HeaderUtils and stays.
 *
 * Runs before {@see DownloadAuditSubscriber}, so the audit entry names the file as it is sent.
 * `tests/EventSubscriber/ContentDispositionSanitizerTest` pins the payloads.
 */
final class ContentDispositionSanitizer implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onResponse', 0]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $disposition = (string) $headers->get('Content-Disposition', '');
        if ($disposition === '') {
            return;
        }
        $headers->set('Content-Disposition', self::sanitize($disposition));
    }

    public static function sanitize(string $disposition): string
    {
        if (stripos($disposition, 'filename*=') !== false) {
            return $disposition;
        }
        $type = stripos($disposition, 'inline') === 0 ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT;
        $position = stripos($disposition, 'filename=');
        if ($position === false) {
            return $type;
        }
        // Everything after "filename=" is the name: a quote inside it is part of what has to go.
        $name = trim(substr($disposition, $position + \strlen('filename=')));
        $name = preg_replace('/^"(.*)"$/s', '$1', $name) ?? $name;
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f"\\\\\/;:*?<>|=]+/u', '_', $name), ' ._');
        if ($name === '') {
            $name = 'download';
        }
        $fallback = (string) preg_replace('/[^\x20-\x7e]|[%\\\\"\/]/u', '_', $name);

        return HeaderUtils::makeDisposition($type, mb_substr($name, 0, 180), mb_substr($fallback, 0, 180));
    }
}
