<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/**
 * How many distinct principals hold the Global Administrator role (GET roleManagement/directory/roleAssignments,
 * filtered to that role). Principals may be users, groups or service principals; only the number is kept, no ids.
 * Active assignments only: eligible assignments (Privileged Identity Management) are another report. The number is
 * an input for the people who review privileged access, so the result is always `info`.
 */
final readonly class PrivilegedRoleCounts
{
    /** Template id of the built-in role "Global Administrator" (Microsoft Entra permissions reference, read 2026-12-26). */
    public const string GLOBAL_ADMIN_ROLE_ID = '62e90394-69f5-4237-9190-012177145e10';

    public const string URL = GraphClient::BASE_URL . 'roleManagement/directory/roleAssignments?$filter=roleDefinitionId%20eq%20%27' . self::GLOBAL_ADMIN_ROLE_ID . '%27';

    public function __construct(public int $globalAdmins)
    {
    }

    /** @param iterable<list<array<string, mixed>>> $pages */
    public static function fromPages(iterable $pages): self
    {
        $principals = [];
        foreach ($pages as $rows) {
            foreach ($rows as $row) {
                if (($row['roleDefinitionId'] ?? self::GLOBAL_ADMIN_ROLE_ID) === self::GLOBAL_ADMIN_ROLE_ID && is_string($row['principalId'] ?? null)) {
                    $principals[$row['principalId']] = true;
                }
            }
        }

        return new self(count($principals));
    }

    public function result(): string
    {
        return 'info';
    }
}
