<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/**
 * What the evidence keeps of the registration report: counts, no names. Disabled accounts are not in Microsoft's
 * report; guests are left out (they authenticate at their home directory).
 */
final readonly class MfaRegistrationCounts
{
    public function __construct(
        public int $members,
        public int $membersRegistered,
        public int $admins,
        public int $adminsRegistered,
    ) {
    }

    /** @param iterable<list<array<string, mixed>>> $pages */
    public static function fromPages(iterable $pages): self
    {
        $members = $registered = $admins = $adminsRegistered = 0;
        foreach ($pages as $rows) {
            foreach ($rows as $row) {
                if (($row['userType'] ?? 'member') !== 'member') {
                    continue;
                }
                ++$members;
                $mfa = ($row['isMfaRegistered'] ?? false) === true;
                $mfa && ++$registered;
                if (($row['isAdmin'] ?? false) === true) {
                    ++$admins;
                    $mfa && ++$adminsRegistered;
                }
            }
        }

        return new self($members, $registered, $admins, $adminsRegistered);
    }

    /** ok = every member account has a second factor registered, deviation = at least one has none, info = no accounts reported. */
    public function result(): string
    {
        if ($this->members === 0) {
            return 'info';
        }

        return $this->membersRegistered === $this->members ? 'ok' : 'deviation';
    }
}
