<?php

declare(strict_types=1);

namespace App\Tests\Http;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the proxy trust of the production configuration: with SYMFONY_TRUSTED_PROXIES
 * unset only the machine itself is a proxy. Reads the real config files, so changing the
 * default or the header list turns these cases red.
 *
 * The first block is an installation like production (no proxy on another machine):
 * client address, HTTPS detection, rate-limit key and audit-log address (all from
 * Request::getClientIp()/isSecure()) are the same as before the default became strict.
 */
final class TrustedProxyDefaultTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);
    }

    #[Test]
    public function configuredDefaultIsLoopbackOnly(): void
    {
        self::assertSame('127.0.0.1,::1', $this->configuredProxies(null));
    }

    #[Test]
    public function productionFrameworkConfigReadsTheParameterAndTheVariable(): void
    {
        $framework = Yaml::parseFile($this->root() . '/config/packages/prod/framework.yaml');

        self::assertSame(
            '%env(default:default_trusted_proxies:SYMFONY_TRUSTED_PROXIES)%',
            $framework['framework']['trusted_proxies'],
        );
    }

    #[Test]
    public function visitorReachingTheAppDirectlyKeepsAddressAndHttps(): void
    {
        $this->applyProxies(null);
        $request = Request::create('https://isms.example.org/login', 'GET', server: [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTPS' => 'on',
        ]);

        self::assertSame('203.0.113.9', $request->getClientIp());
        self::assertTrue($request->isSecure());
    }

    #[Test]
    public function proxyOnTheSameMachineIsStillTrusted(): void
    {
        $this->applyProxies(null);
        $request = Request::create('http://isms.example.org/login', 'GET', server: [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertSame('203.0.113.9', $request->getClientIp());
        self::assertTrue($request->isSecure());
    }

    #[Test]
    public function forgedHeaderFromAnyOtherAddressIsIgnored(): void
    {
        $this->applyProxies(null);
        foreach (['198.51.100.7', '10.0.0.5', '172.18.0.2', '192.168.1.20', 'fd00::5'] as $peer) {
            $request = Request::create('http://isms.example.org/', 'GET', server: [
                'REMOTE_ADDR' => $peer,
                'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ]);

            self::assertSame($peer, $request->getClientIp(), $peer);
            self::assertFalse($request->isSecure(), $peer);
        }
    }

    #[Test]
    public function proxyOnAnotherMachineIsTrustedOnceTheVariableNamesIt(): void
    {
        $this->applyProxies('10.0.0.0/8');
        $request = Request::create('http://isms.example.org/', 'GET', server: [
            'REMOTE_ADDR' => '10.0.0.5',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertSame('203.0.113.9', $request->getClientIp());
        self::assertTrue($request->isSecure());
    }

    private function applyProxies(?string $env): void
    {
        Request::setTrustedProxies(explode(',', $this->configuredProxies($env)), $this->headerSet());
    }

    /** The value Symfony gets for trusted_proxies, given SYMFONY_TRUSTED_PROXIES (null = unset). */
    private function configuredProxies(?string $env): string
    {
        $services = Yaml::parseFile($this->root() . '/config/services.yaml', Yaml::PARSE_CUSTOM_TAGS);

        return $env !== null && $env !== '' ? $env : $services['parameters']['default_trusted_proxies'];
    }

    private function headerSet(): int
    {
        $map = [
            'x-forwarded-for' => Request::HEADER_X_FORWARDED_FOR,
            'x-forwarded-host' => Request::HEADER_X_FORWARDED_HOST,
            'x-forwarded-proto' => Request::HEADER_X_FORWARDED_PROTO,
            'x-forwarded-port' => Request::HEADER_X_FORWARDED_PORT,
            'x-forwarded-prefix' => Request::HEADER_X_FORWARDED_PREFIX,
        ];
        $framework = Yaml::parseFile($this->root() . '/config/packages/prod/framework.yaml');
        $set = 0;
        foreach ($framework['framework']['trusted_headers'] as $header) {
            $set |= $map[$header];
        }

        return $set;
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
