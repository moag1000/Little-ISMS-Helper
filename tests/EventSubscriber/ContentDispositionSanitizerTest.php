<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\ContentDispositionSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/** S37a / N8: a record's text in a file name never changes what the header says. */
final class ContentDispositionSanitizerTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function injections(): iterable
    {
        yield 'quote and second parameter' => ['attachment; filename="dora-initial-INC-1"; filename="x.html".json"'];
        yield 'semicolon' => ['attachment; filename="a;b.json"'];
        yield 'path' => ['attachment; filename="../../etc/passwd"'];
        yield 'crlf' => ["attachment; filename=\"a\r\nSet-Cookie: x=1.json\""];
        yield 'umlaut' => ['inline; filename="Bericht äöü.pdf"'];
    }

    #[Test]
    #[DataProvider('injections')]
    public function theNameStaysOneParameterWithoutQuotesSeparatorsOrControlCharacters(string $header): void
    {
        $clean = ContentDispositionSanitizer::sanitize($header);

        self::assertSame(1, preg_match('/^(attachment|inline); filename=("?)[^";\\\\\/\x00-\x1f]+\2(; filename\*=utf-8\'\'[A-Za-z0-9%._-]+)?$/', $clean), $clean);
        self::assertSame(1, substr_count($clean, 'filename='));
    }

    #[Test]
    public function aPlainNameKeepsItsTextAndATypeKeepsItsKind(): void
    {
        self::assertSame('attachment; filename=nis2-mus-initial-INC-2026-001.json', ContentDispositionSanitizer::sanitize('attachment; filename="nis2-mus-initial-INC-2026-001.json"'));
        self::assertStringStartsWith('inline; ', ContentDispositionSanitizer::sanitize('inline; filename="soa.pdf"'));
    }

    #[Test]
    public function aHeaderBuiltByHeaderUtilsIsLeftAlone(): void
    {
        $built = "attachment; filename=a.csv; filename*=utf-8''%C3%A4.csv";

        self::assertSame($built, ContentDispositionSanitizer::sanitize($built));
    }

    #[Test]
    public function theSubscriberRewritesTheResponseHeader(): void
    {
        $response = new Response('', 200, ['Content-Disposition' => 'attachment; filename="x"; filename="y.json"']);
        (new ContentDispositionSanitizer())->onResponse(new ResponseEvent(
            $this->createStub(KernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        ));

        self::assertSame(1, substr_count((string) $response->headers->get('Content-Disposition'), 'filename='));
        self::assertLessThanOrEqual(2, substr_count((string) $response->headers->get('Content-Disposition'), '"'));
    }
}
