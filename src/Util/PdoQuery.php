<?php

declare(strict_types=1);

namespace App\Util;

use App\Exception\Io\IoException;

/** A PDO query that fails loudly: `PDO::query()` returns false on error unless exceptions are enabled. */
final class PdoQuery
{
    public static function statement(\PDO $pdo, string $sql): \PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new IoException('Database query failed.');
        }

        return $statement;
    }
}
