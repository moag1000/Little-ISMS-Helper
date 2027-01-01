<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The stored strings of a backed enum, for `#[Assert\Choice(callback: [X::class, 'values'])]`.
 *
 * One definition of the allowed states: the enum. The entity's validation derives from it, so a value the
 * enum does not know is refused on every write path that validates (form, REST, MCP, import).
 */
trait HasValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => (string) $case->value, self::cases());
    }
}
