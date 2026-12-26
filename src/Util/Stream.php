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

    /** Reads a whole file or fails loudly (instead of handing `false` to preg_match(), json_decode() and friends). */
    public static function read(string $path): string
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new IoException(sprintf('Cannot read "%s"', $path), $path);
        }

        return $content;
    }
}
