<?php

declare(strict_types=1);

namespace App\Util;

/** Narrows a container parameter (`AbstractController::getParameter()` returns every scalar, array, enum and null) to the string it must be. */
final class Param
{
    public static function string(mixed $value): string
    {
        if (!is_string($value)) {
            // @intentional-assertion: a kernel.* path parameter is always a string; anything else is a container misconfiguration.
            throw new \LogicException('Container parameter is not a string.');
        }

        return $value;
    }

    /**
     * Narrows a class name that arrives as a string (backup file, import row, tracking table) to a class-string.
     *
     * @return class-string
     */
    public static function classString(string $value): string
    {
        if (!class_exists($value)) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf('Unknown class "%s".', $value), 'class');
        }

        return $value;
    }

    /**
     * A value that an external library (OTP, mailer, …) refuses to take empty.
     *
     * @return non-empty-string
     */
    public static function nonEmpty(?string $value, string $name): string
    {
        if ($value === null || $value === '') {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf('%s must not be empty.', $name), $name);
        }

        return $value;
    }
}
