<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence\Entra;

use App\Service\Evidence\Entra\GraphClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every endpoint the adapter may call has a row in the source register, with the date its page was read. */
final class EntraSourcesRegisterTest extends TestCase
{
    #[Test]
    public function everyEndpointIsRegisteredWithItsSource(): void
    {
        $register = (string) file_get_contents(dirname(__DIR__, 4) . '/docs/features/ENTRA_SOURCES.md');
        self::assertNotSame('', $register);
        foreach (GraphClient::ENDPOINTS as $url) {
            $path = '/' . ltrim(substr($url, strlen(GraphClient::BASE_URL) - 1), '/');
            self::assertStringContainsString($path, $register, sprintf('Endpoint %s is not in docs/features/ENTRA_SOURCES.md.', $path));
        }
        self::assertStringContainsString('v1.0', $register);
        self::assertMatchesRegularExpression('/read on \*\*\d{4}-\d{2}-\d{2}\*\*/', $register);
    }
}
