<?php

declare(strict_types=1);

namespace App\Util;

/** The id of an entity that is only known as `object` (records read by class name, imports, restores). */
final class EntityId
{
    public static function of(object $entity): ?int
    {
        if (!method_exists($entity, 'getId')) {
            return null;
        }
        $id = $entity->getId();

        return is_int($id) ? $id : null;
    }
}
