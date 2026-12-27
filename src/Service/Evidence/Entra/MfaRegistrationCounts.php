<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/**
 * What the evidence keeps of the registration report: counts, no names. Disabled accounts are not in Microsoft's
 * report; guests are only counted (they authenticate at their home directory).
 */
final readonly class MfaRegistrationCounts
{
    public function __construct(
        public int $members,
        public int $membersRegistered,
        public int $admins,
        public int $adminsRegistered,
        public int $guests = 0,
    ) {
    }

    /** @param iterable<list<array<string, mixed>>> $pages */
    public static function fromPages(iterable $pages): self
    {
        $members = $registered = $admins = $adminsRegistered = $guests = 0;
        foreach ($pages as $rows) {
            foreach ($rows as $row) {
                $type = $row['userType'] ?? 'member';
                if ($type !== 'member') {
                    $type === 'guest' && ++$guests;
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

        return new self($members, $registered, $admins, $adminsRegistered, $guests);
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
