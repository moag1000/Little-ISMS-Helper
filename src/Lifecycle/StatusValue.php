<?php

declare(strict_types=1);

namespace App\Lifecycle;

/**
 * The status of a lifecycle-managed record as the string the workflows, the transition matrices and the messages use.
 * Some entities keep a plain string (Document, Supplier), others a backed enum (Risk, Incident): a `(string)` cast
 * works for the first and is always an Error for the second. Every place that needs the status as text reads it here.
 */
final class StatusValue
{
    public static function of(object $entity): string
    {
        return self::text(method_exists($entity, 'getStatus') ? $entity->getStatus() : null);
    }

    /** A status value (string, enum or null, e.g. an old value out of a change set) as text. */
    public static function text(mixed $status): string
    {
        if ($status instanceof \BackedEnum) {
            return (string) $status->value;
        }

        return \is_scalar($status) ? (string) $status : '';
    }
}
