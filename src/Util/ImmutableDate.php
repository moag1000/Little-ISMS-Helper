<?php

declare(strict_types=1);

namespace App\Util;

/**
 * The one conversion for entity date setters: date columns are mapped `*_IMMUTABLE`
 * (DBAL refuses a mutable value there at flush), while callers — forms with the default
 * `input: datetime`, imports, older services — may still hand in a `\DateTime`.
 *
 * An immutable value passes through unchanged (same instance), so a setter that receives
 * one keeps identity; a mutable value is copied, so later changes by the caller no longer
 * reach the entity.
 */
final class ImmutableDate
{
    public static function of(?\DateTimeInterface $value): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }

        return \DateTimeImmutable::createFromInterface($value);
    }
}
