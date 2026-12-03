<?php

declare(strict_types=1);

namespace App\Tests\Service\OAuth;

use App\Service\OAuth\RedirectUriPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** O1: the redirect URI is where a code goes; registration and matching are strict. */
final class RedirectUriPolicyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'foreign host' => ['https://evil.example/callback'];
        yield 'lookalike host' => ['https://claude.ai.evil.example/api/mcp/auth_callback'];
        yield 'subdomain of allowed host' => ['https://evil.claude.ai/callback'];
        yield 'http on a public host' => ['http://claude.ai/api/mcp/auth_callback'];
        yield 'custom scheme' => ['myapp://callback'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'userinfo' => ['https://claude.ai@evil.example/callback'];
        yield 'userinfo with allowed host' => ['https://user:pw@claude.ai/callback'];
        yield 'fragment' => ['https://claude.ai/callback#x'];
        yield 'backslash' => ['https://claude.ai\\@evil.example/'];
        yield 'whitespace' => ["https://claude.ai/cb\n.evil"];
        yield 'other path on claude.ai' => ['https://claude.ai/some/other/page'];
        yield 'query on the callback' => ['https://claude.ai/api/mcp/auth_callback?x=1'];
        yield 'port on claude.ai' => ['https://claude.ai:8443/api/mcp/auth_callback'];
        yield 'empty' => [''];
        yield 'too long' => ['https://claude.ai/' . str_repeat('a', 300)];
    }

    #[Test]
    #[DataProvider('refused')]
    public function registrationRefuses(string $uri): void
    {
        self::assertFalse((new RedirectUriPolicy())->isRegistrable($uri), $uri);
    }

    #[Test]
    public function registrationAcceptsClaudeAndLoopback(): void
    {
        $policy = new RedirectUriPolicy();
        foreach (['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback', 'http://localhost:3118/callback', 'http://127.0.0.1/callback', 'http://[::1]:9/cb'] as $uri) {
            self::assertTrue($policy->isRegistrable($uri), $uri);
        }
    }

    #[Test]
    public function configuredExtraHostsAreAccepted(): void
    {
        $policy = new RedirectUriPolicy('app.example.org, other.example');
        self::assertTrue($policy->isRegistrable('https://app.example.org/cb'), 'extra hosts keep their own path');
        self::assertFalse((new RedirectUriPolicy())->isRegistrable('https://app.example.org/cb'));
    }

    #[Test]
    public function aRequestedUriMustEqualARegisteredOneExactly(): void
    {
        $policy = new RedirectUriPolicy();
        $registered = ['https://claude.ai/api/mcp/auth_callback'];

        self::assertTrue($policy->matches($registered, 'https://claude.ai/api/mcp/auth_callback'));
        foreach (['https://claude.ai/api/mcp/auth_callback/', 'https://claude.ai/api/mcp/auth_callback?x=1', 'https://claude.ai/api/mcp/other',
            'http://claude.ai/api/mcp/auth_callback', 'https://claude.ai:444/api/mcp/auth_callback', 'https://CLAUDE.ai.evil/api/mcp/auth_callback', ''] as $other) {
            self::assertFalse($policy->matches($registered, $other), $other);
        }
    }

    #[Test]
    public function loopbackIgnoresThePortOnlyNotHostPathOrQuery(): void
    {
        $policy = new RedirectUriPolicy();
        $registered = ['http://localhost:3118/callback'];

        self::assertTrue($policy->matches($registered, 'http://localhost:55555/callback'));
        self::assertTrue($policy->matches($registered, 'http://localhost/callback'));
        self::assertFalse($policy->matches($registered, 'http://127.0.0.1:3118/callback'), 'host must stay the registered one');
        self::assertFalse($policy->matches($registered, 'http://localhost:3118/other'));
        self::assertFalse($policy->matches($registered, 'http://localhost:3118/callback?next=x'));
        self::assertFalse($policy->matches($registered, 'https://localhost:3118/callback'));
        self::assertFalse($policy->matches(['https://claude.ai/api/mcp/auth_callback'], 'https://claude.ai:9999/api/mcp/auth_callback'), 'a port wildcard is for loopback only');
    }
}
