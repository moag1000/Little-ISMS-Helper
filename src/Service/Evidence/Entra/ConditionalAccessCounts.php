<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/**
 * Enforcement, not registration: counts of Conditional Access policies (GET identity/conditionalAccess/policies),
 * read against Microsoft's resource documentation (see docs/features/ENTRA_SOURCES.md).
 *
 * A policy is **broad** (counts as "MFA for everyone") only when all of this holds, each point from the documentation:
 *  - `state` is `enabled` (the other documented values are `disabled` and `enabledForReportingButNotEnforced`);
 *  - `conditions.users.includeUsers` contains `All` and `conditions.applications.includeApplications` contains `All`;
 *  - the grant controls demand MFA on their own: built-in control `mfa` with operator `AND`, or `mfa` as the only
 *    control (with operator `OR`, any other listed control — device compliance, terms of use, custom control —
 *    would let a sign-in pass without MFA);
 *  - no other condition narrows the scope (risk levels, platforms, locations, devices, authentication flows, an
 *    application filter, client app types other than `all`).
 * Exclusions (users, groups, roles, guests, applications) do not disqualify, they are counted.
 * A policy that demands an authentication strength instead (`grantControls.authenticationStrength`) is counted
 * separately and not judged: the documentation does not list the strengths' contents in the policy. Anything the code
 * does not know (a new `state`, grant control or shape) is counted as `unrecognised` and never as `ok`.
 */
final readonly class ConditionalAccessCounts
{
    private const array STATES = ['enabled', 'disabled', 'enabledForReportingButNotEnforced'];

    public function __construct(
        public int $enabled,
        public int $broadMfa,
        public int $broadMfaWithExclusions,
        public int $narrowedMfa,
        public int $authenticationStrength,
        public int $reportOnly,
        public int $unrecognised,
        public ?bool $securityDefaults = null,
    ) {
    }

    /** @param iterable<list<array<string, mixed>>> $pages */
    public static function fromPages(iterable $pages, ?bool $securityDefaults = null): self
    {
        $enabled = $broad = $withExclusions = $narrowed = $strength = $reportOnly = $unrecognised = 0;
        foreach ($pages as $rows) {
            foreach ($rows as $policy) {
                $state = $policy['state'] ?? null;
                if (!is_string($state) || !in_array($state, self::STATES, true)) {
                    ++$unrecognised;
                    continue;
                }
                if ($state === 'enabledForReportingButNotEnforced') {
                    ++$reportOnly;
                    continue;
                }
                if ($state !== 'enabled') {
                    continue;
                }
                ++$enabled;
                $users = self::block($policy, 'conditions', 'users');
                $apps = self::block($policy, 'conditions', 'applications');
                $grant = self::block($policy, 'grantControls');
                if (!in_array('All', self::list($users, 'includeUsers'), true) || !in_array('All', self::list($apps, 'includeApplications'), true)) {
                    continue;
                }
                $controls = self::list($grant, 'builtInControls');
                if (self::present($grant['authenticationStrength'] ?? null)) {
                    ++$strength;
                    continue;
                }
                $others = count($controls) - (in_array('mfa', $controls, true) ? 1 : 0)
                    + count(self::list($grant, 'customAuthenticationFactors')) + count(self::list($grant, 'termsOfUse'));
                if (!in_array('mfa', $controls, true) || (($grant['operator'] ?? null) !== 'AND' && $others > 0)) {
                    continue;
                }
                if (self::narrowed($policy)) {
                    ++$narrowed;
                    continue;
                }
                ++$broad;
                foreach (['excludeUsers', 'excludeGroups', 'excludeRoles'] as $key) {
                    if (self::list($users, $key) !== []) {
                        ++$withExclusions;
                        continue 2;
                    }
                }
                if (self::list($apps, 'excludeApplications') !== [] || self::present($users['excludeGuestsOrExternalUsers'] ?? null)) {
                    ++$withExclusions;
                }
            }
        }

        return new self($enabled, $broad, $withExclusions, $narrowed, $strength, $reportOnly, $unrecognised, $securityDefaults);
    }

    /**
     * ok = an enabled broad policy exists, or Security Defaults are on (Microsoft: they make all users register for
     * MFA and prompt when necessary). Otherwise only a hint — other routes exist that this report does not show.
     */
    public function result(): string
    {
        return $this->broadMfa > 0 || $this->securityDefaults === true ? 'ok' : 'info';
    }

    /** @param array<string, mixed> $policy */
    private static function narrowed(array $policy): bool
    {
        $conditions = self::block($policy, 'conditions');
        foreach (['signInRiskLevels', 'userRiskLevels', 'insiderRiskLevels', 'servicePrincipalRiskLevels'] as $key) {
            if (array_diff(self::list($conditions, $key), ['none']) !== []) {
                return true;
            }
        }
        foreach (['platforms', 'locations', 'devices', 'authenticationFlows'] as $key) {
            if (self::present($conditions[$key] ?? null)) {
                return true;
            }
        }
        $clientTypes = self::list($conditions, 'clientAppTypes');
        if ($clientTypes !== [] && !in_array('all', $clientTypes, true)) {
            return true;
        }

        return self::present(self::block($policy, 'conditions', 'applications')['applicationFilter'] ?? null);
    }

    /** Non-empty: a list with entries or an object with at least one non-empty value (an empty shell means "not set"). */
    private static function present(mixed $value): bool
    {
        if (!is_array($value)) {
            return $value !== null && $value !== '';
        }
        foreach ($value as $key => $inner) {
            if ($key === '@odata.type') {
                continue;
            }
            if (self::present($inner)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $node
     * @return list<string>
     */
    private static function list(array $node, string $key): array
    {
        return array_values(array_filter((array) ($node[$key] ?? []), 'is_string'));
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
