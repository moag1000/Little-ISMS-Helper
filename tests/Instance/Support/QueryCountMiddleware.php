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

    public static function hit(): void
    {
        ++self::$count;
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
                        return new class (parent::prepare($sql)) extends AbstractStatementMiddleware {
                            #[\Override]
                            public function execute(): Result
                            {
                                QueryCountMiddleware::hit();

                                return parent::execute();
                            }
                        };
                    }

                    #[\Override]
                    public function query(string $sql): Result
                    {
                        QueryCountMiddleware::hit();

                        return parent::query($sql);
                    }

                    #[\Override]
                    public function exec(string $sql): int|string
                    {
                        QueryCountMiddleware::hit();

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
