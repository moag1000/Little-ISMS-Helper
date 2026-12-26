<?php

declare(strict_types=1);

namespace App\Util;

use App\Exception\Io\IoException;

/** Opens a PHP stream or fails loudly, so callers hold a resource and never a `false` that fputcsv() and friends would reject later. */
final class Stream
{
    /** @return resource */
    public static function open(string $target, string $mode): mixed
    {
        $handle = @fopen($target, $mode);
        if ($handle === false) {
            throw new IoException(sprintf('Cannot open stream "%s" (%s)', $target, $mode), $target);
        }

        return $handle;
    }
}
