<?php

declare(strict_types=1);

namespace App\Tests\Instance\Support;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Counts every statement the database driver executes in this PHP process (instance environment only).
 * {@see QueryCountSubscriber} resets the count per request and sends it as `X-Query-Count`.
 */
final class QueryCountMiddleware implements Middleware
{
    private static int $count = 0;

    public static function count(): int
    {
        return self::$count;
    }

    public static function reset(): void
    {
        self::$count = 0;
    }

    public static function hit(?string $sql = null): void
    {
        ++self::$count;
        // Local measuring aid: INSTANCE_QUERY_LOG=/path appends every statement (tests/Instance/bin/measure.sh).
        if ($sql !== null && ($log = getenv('INSTANCE_QUERY_LOG')) !== false && $log !== '') {
            $frames = [];
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
                if (isset($frame['file']) && str_contains($frame['file'], '/src/') && !str_contains($frame['file'], '/vendor/') && !str_contains($frame['file'], '/Repository/')) {
                    $frames[] = basename($frame['file'], '.php') . '::' . ($frame['function'] ?? '') . ':' . ($frame['line'] ?? 0);
                }
            }
            $caller = implode(' < ', $frames);
            @file_put_contents($log, $caller . "\t" . str_replace("\n", ' ', $sql) . "\n", FILE_APPEND);
        }
    }

    #[\Override]
    public function wrap(Driver $driver): Driver
    {
        return new class ($driver) extends AbstractDriverMiddleware {
            #[\Override]
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                return new class (parent::connect($params)) extends AbstractConnectionMiddleware {
                    #[\Override]
                    public function prepare(string $sql): Statement
                    {
                        return new class (parent::prepare($sql), $sql) extends AbstractStatementMiddleware {
                            public function __construct(Statement $statement, private readonly string $sql)
                            {
                                parent::__construct($statement);
                            }

                            #[\Override]
                            public function execute(): Result
                            {
                                QueryCountMiddleware::hit($this->sql);

                                return parent::execute();
                            }
                        };
                    }

                    #[\Override]
                    public function query(string $sql): Result
                    {
                        QueryCountMiddleware::hit($sql);

                        return parent::query($sql);
                    }

                    #[\Override]
                    public function exec(string $sql): int|string
                    {
                        QueryCountMiddleware::hit($sql);

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
