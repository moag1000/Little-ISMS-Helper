<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\PublicUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** #1210: SSO start in production needs a public https DEFAULT_URI, not the .env placeholder. */
final class PublicUrlGeneratorPublicHttpsTest extends TestCase
{
    /** @return iterable<string, array{?string, bool}> */
    public static function addresses(): iterable
    {
        yield 'unset' => [null, false];
        yield 'empty' => ['', false];
        yield 'env placeholder' => ['http://localhost', false];
        yield 'https localhost' => ['https://localhost', false];
        yield 'plain http' => ['http://isms.example.com', false];
        yield 'public https' => ['https://isms.example.com', true];
        yield 'public https with path' => ['https://isms.example.com/app', true];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function onlyAPublicHttpsAddressPasses(?string $defaultUri, bool $expected): void
    {
        $generator = new PublicUrlGenerator($this->createStub(UrlGeneratorInterface::class), $defaultUri);

        self::assertSame($expected, $generator->isPublicHttps());
    }
}
