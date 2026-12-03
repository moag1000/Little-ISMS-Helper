<?php

declare(strict_types=1);

namespace App\Tests\Security\Token;

use App\Security\Token\PublicLinkToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PublicLinkTokenTest extends TestCase
{
    #[Test]
    public function theStoredHashIsNotATokenAndATokenMatchesItsHash(): void
    {
        $token = PublicLinkToken::issue();
        $hash = PublicLinkToken::hash($token);

        self::assertSame(64, strlen($token));
        self::assertSame(PublicLinkToken::HASH_LENGTH, strlen($hash));
        self::assertTrue(PublicLinkToken::matches($hash, $token));
        self::assertFalse(PublicLinkToken::matches($hash, $hash), 'a leaked hash must not open the link');
        self::assertFalse(PublicLinkToken::matches(null, $token));
        self::assertFalse(PublicLinkToken::matches('', ''));
    }

    #[Test]
    public function tokensDiffer(): void
    {
        self::assertNotSame(PublicLinkToken::issue(), PublicLinkToken::issue());
    }
}
