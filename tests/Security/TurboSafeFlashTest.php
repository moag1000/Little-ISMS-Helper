<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\TurboSafeFlash;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** #1787: a page Turbo fetches first and the browser then loads in full must still show its flash message. */
final class TurboSafeFlashTest extends TestCase
{
    private function requestWith(string $type, string $message, bool $turbo): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add($type, $message);
        $request = new Request();
        $request->setSession($session);
        if ($turbo) {
            $request->headers->set('X-Turbo-Request-Id', 'abc');
        }

        return $request;
    }

    #[Test]
    public function aTurboFetchOnlyReadsTheMessage(): void
    {
        $request = $this->requestWith('mfa_error', 'Code wrong', true);

        self::assertSame(['Code wrong'], TurboSafeFlash::read($request, 'mfa_error'));
        self::assertSame(['Code wrong'], TurboSafeFlash::read($request, 'mfa_error'));
    }

    #[Test]
    public function theFullPageLoadUsesItUp(): void
    {
        $request = $this->requestWith('mfa_error', 'Code wrong', false);

        self::assertSame(['Code wrong'], TurboSafeFlash::read($request, 'mfa_error'));
        self::assertSame([], TurboSafeFlash::read($request, 'mfa_error'));
    }

    #[Test]
    public function aRequestWithoutSessionHasNothingToShow(): void
    {
        self::assertSame([], TurboSafeFlash::read(new Request(), 'warning'));
    }
}
