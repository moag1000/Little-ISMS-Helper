<?php

declare(strict_types=1);

namespace App\Tests\Deployment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Yaml\Yaml;

/**
 * Production log: a login POST without `_username` is answered 400 (correct) but was logged at ERROR,
 * which the prod handler (fingers_crossed at "error") flushed as noise. Client mistakes (4xx the application
 * throws on purpose) are logged below "error"; real errors keep their level.
 */
final class ClientErrorLogLevelTest extends TestCase
{
    private const BELOW_ERROR = ['debug', 'info', 'notice', 'warning'];

    /** @return array<string, array{log_level?: string, status_code?: int}> */
    private function mapping(): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/packages/framework.yaml');

        return $config['framework']['exceptions'] ?? [];
    }

    #[Test]
    public function badRequestIsLoggedBelowError(): void
    {
        $entry = $this->mapping()[BadRequestHttpException::class] ?? null;
        self::assertNotNull($entry, 'BadRequestHttpException needs a log_level entry in framework.yaml');
        self::assertContains($entry['log_level'] ?? null, self::BELOW_ERROR);
        self::assertSame(400, $entry['status_code'] ?? null);
    }

    #[Test]
    public function noServerErrorIsDowngraded(): void
    {
        foreach ($this->mapping() as $class => $entry) {
            if (!is_subclass_of($class, \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface::class)) {
                self::fail($class . ' is no HTTP exception; only client errors may be downgraded here');
            }
            self::assertLessThan(500, $entry['status_code'] ?? 500, $class . ': a 5xx must keep its error level');
            self::assertContains($entry['log_level'] ?? null, self::BELOW_ERROR, $class);
        }
    }
}
