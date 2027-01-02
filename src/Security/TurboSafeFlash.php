<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Flash messages of a page that Turbo may fetch first and the browser then loads in full (#1787): the fetch only
 * reads them, the full load uses them up, so the message is still there when the person sees the page.
 */
final class TurboSafeFlash
{
    /**
     * @return list<string>
     */
    public static function read(Request $request, string $type): array
    {
        if (!$request->hasSession()) {
            return [];
        }
        $session = $request->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return [];
        }
        $bag = $session->getFlashBag();
        $messages = $request->headers->has('X-Turbo-Request-Id') ? $bag->peek($type) : $bag->get($type);

        return array_values(array_filter($messages, 'is_string'));
    }
}
