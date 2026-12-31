<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\PasswordChangeRequiredSubscriber;
use App\Security\Mfa\MfaLoginListener;
use App\Security\SetupAccessChecker;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** #1759: a password somebody else typed locks every page except the form to replace it. */
#[AllowMockObjectsWithoutExpectations]
final class PasswordChangeRequiredSubscriberTest extends TestCase
{
    #[Test]
    public function everyPageLeadsToTheProfileFormWhileThePasswordIsTemporary(): void
    {
        $response = $this->dispatch('/de/dashboard', $this->flagged())->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/de/profile/edit', $response->getTargetUrl());
    }

    /** @return iterable<string, array{string}> */
    public static function openPaths(): iterable
    {
        yield 'the form itself' => ['/de/profile/edit'];
        yield 'logout' => ['/de/logout'];
        yield 'mfa challenge' => ['/de/mfa-challenge'];
        yield 'assets' => ['/assets/app.js'];
    }

    #[Test]
    #[DataProvider('openPaths')]
    public function theWayToChangeItStaysOpen(string $path): void
    {
        self::assertNull($this->dispatch($path, $this->flagged())->getResponse());
    }

    #[Test]
    public function anAccountWithItsOwnPasswordIsNotHeld(): void
    {
        self::assertNull($this->dispatch('/de/dashboard', new User())->getResponse());
    }

    #[Test]
    public function thePersonsOwnPasswordEndsTheLock(): void
    {
        $user = $this->flagged();
        $user->setPassword('hash-the-person-chose');
        self::assertFalse($user->isPasswordChangeRequired());
        self::assertNull($this->dispatch('/de/dashboard', $user)->getResponse());
    }

    #[Test]
    public function anAccountWithExternalSignInGetsNoFlag(): void
    {
        $user = new User();
        $user->setAuthProvider('azure_oauth');
        $user->requirePasswordChange();
        self::assertFalse($user->isPasswordChangeRequired());
    }

    private function flagged(): User
    {
        $user = new User();
        $user->setAuthProvider('local');
        $user->setPassword('temporary-hash');
        $user->requirePasswordChange();
        self::assertTrue($user->isPasswordChangeRequired());

        return $user;
    }

    private function dispatch(string $path, User $user): RequestEvent
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('getFirewallConfig')->willReturn(new FirewallConfig(MfaLoginListener::FIREWALL, 'x'));

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/de/profile/edit');

        $setup = $this->createStub(SetupAccessChecker::class);
        $setup->method('isSetupComplete')->willReturn(true);

        $request = Request::create($path);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        (new PasswordChangeRequiredSubscriber($security, $urlGenerator, $setup))->onKernelRequest($event);

        return $event;
    }
}
