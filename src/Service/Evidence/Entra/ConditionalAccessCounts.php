<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/**
 * Enforcement, not registration: counts of Conditional Access policies (GET identity/conditionalAccess/policies).
 * A policy counts as "requires MFA for everyone" when it is switched on (`state` = enabled — report-only does not
 * enforce), includes all users and all applications and has the built-in grant control `mfa`. Exclusions (emergency
 * access accounts, groups, roles) are counted, not named. Policies that reach the same end through an authentication
 * strength, Security Defaults or per-user MFA are not recognised: the result is then `info`, never `deviation`.
 */
final readonly class ConditionalAccessCounts
{
    public function __construct(
        public int $enabled,
        public int $requireMfaForAll,
        public int $requireMfaForAllWithExclusions,
    ) {
    }

    /** @param iterable<list<array<string, mixed>>> $pages */
    public static function fromPages(iterable $pages): self
    {
        $enabled = $all = $withExclusions = 0;
        foreach ($pages as $rows) {
            foreach ($rows as $policy) {
                if (($policy['state'] ?? '') !== 'enabled') {
                    continue;
                }
                ++$enabled;
                $users = self::block($policy, 'conditions', 'users');
                $apps = self::block($policy, 'conditions', 'applications');
                $controls = self::block($policy, 'grantControls');
                if (!in_array('All', (array) ($users['includeUsers'] ?? []), true)
                    || !in_array('All', (array) ($apps['includeApplications'] ?? []), true)
                    || !in_array('mfa', (array) ($controls['builtInControls'] ?? []), true)) {
                    continue;
                }
                ++$all;
                if ((array) ($users['excludeUsers'] ?? []) !== [] || (array) ($users['excludeGroups'] ?? []) !== [] || (array) ($users['excludeRoles'] ?? []) !== []) {
                    ++$withExclusions;
                }
            }
        }

        return new self($enabled, $all, $withExclusions);
    }

    /** ok = at least one enabled policy requires MFA for all users on all applications; otherwise only a hint (other routes exist). */
    public function result(): string
    {
        return $this->requireMfaForAll > 0 ? 'ok' : 'info';
    }

    /**
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    private static function block(array $policy, string ...$path): array
    {
        $node = $policy;
        foreach ($path as $key) {
            $node = is_array($node[$key] ?? null) ? $node[$key] : [];
        }

        return $node;
    }
}
