<?php

declare(strict_types=1);

namespace App\Controller\Trait;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server side of the `autosave` Stimulus controller (settings forms only): the form is posted with
 * `_autosave=1`; the answer is 204 without a flash and without a redirect, so a background save
 * neither toasts nor moves the page. A normal POST (the save button, no JavaScript) is unchanged.
 */
trait AutosaveResponseTrait
{
    private function isAutosave(Request $request): bool
    {
        return $request->request->getBoolean('_autosave');
    }

    private function autosaved(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
