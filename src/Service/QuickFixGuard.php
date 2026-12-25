<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\SystemSettingsRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Decides whether the public-fallback Quick-Fix UI is reachable for the
 * current request.
 *
 * Two levels:
 *
 *  - mayAccess(): the status page (counts only, no SQL) and job polling.
 *    Defaults to OPEN (no auth) so an operator sees why an instance is broken.
 *  - mayRunPrivileged(): everything that changes the database — applying
 *    migrations, schema reconcile, force-mark-executed, phantom-diff marking,
 *    schema force-update, data repair, workflow sync. Needs mayAccess() AND
 *    either a logged-in ROLE_SUPER_ADMIN or the installer token. S33: applying
 *    migrations was anonymous until then, so anyone who reached the page chose
 *    when data-moving migrations ran (before the operator's backup).
 *
 * Admins can tighten mayAccess() via three optional toggles in the
 * `quick_fix` settings category:
 *
 *  - require_installer_token  — match header / query param / cookie against
 *                               `var/setup-token` (random token written by
 *                               composer post-install-cmd; valid 90 days,
 *                               every privileged use is audit-logged)
 *  - allow_in_dev_only        — only reachable in dev environment
 *  - ip_allowlist             — comma-separated exact IPs and/or CIDR ranges
 *                               (e.g. `10.0.0.5, 192.168.1.0/24, ::1`),
 *                               matched via Symfony IpUtils; empty = disabled
 */
class QuickFixGuard
{
    public function __construct(
        private readonly SystemSettingsRepository $settings,
        private readonly KernelInterface $kernel,
        private readonly ?Security $security = null,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** Days the installer token works after it was written; a super admin rotates it on the settings page (Z-09). */
    public const int INSTALLER_TOKEN_DAYS = 90;

    /** Request header that carries the token without a URL (the link's `?token=` ends up in access logs). */
    public const string TOKEN_HEADER = 'X-Quick-Fix-Token';

    private ?Request $tokenUseLoggedFor = null;

    public function mayAccess(Request $request): bool
    {
        if ($this->requireInstallerToken() && !$this->tokenMatches($request)) {
            return false;
        }
        if ($this->allowInDevOnly() && $this->kernel->getEnvironment() !== 'dev') {
            return false;
        }
        $allowlist = $this->ipAllowlist();
        if ($allowlist !== []) {
            $clientIp = (string) $request->getClientIp();
            // IpUtils::checkIp matches both exact IPs and CIDR ranges (IPv4 +
            // IPv6). A bare in_array() never matched a CIDR entry, so an
            // operator who entered their subnet (the natural notation) locked
            // everyone — including themselves — out.
            if ($clientIp === '' || !IpUtils::checkIp($clientIp, $allowlist)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Data-changing / destructive Quick-Fix actions: a super admin session or
     * the installer token (query param / cookie, see tokenMatches()).
     */
    public function mayRunPrivileged(Request $request): bool
    {
        if (!$this->mayAccess($request)) {
            return false;
        }
        if ($this->tokenMatches($request)) {
            $this->recordTokenUse($request);

            return true;
        }
        try {
            return $this->security?->isGranted('ROLE_SUPER_ADMIN') ?? false;
        } catch (\Throwable $e) {
            $this->logger?->warning('Super-admin check unavailable: {msg}', ['msg' => $e->getMessage()]);
            return false;
        }
    }

    public function fallbackUiEnabled(): bool
    {
        return (bool) $this->readSetting('fallback_ui_enabled', true);
    }

    public function isTokenRequired(): bool
    {
        return $this->requireInstallerToken();
    }

    /**
     * The installer token, written to `var/setup-token` when it is missing (Docker builds run
     * Composer without scripts, so no token exists there). Only for the super admin's settings
     * page, which shows the Quick-Fix link with token to keep for a deploy whose login breaks.
     */
    /** The installer token, null when `var/setup-token` is missing or empty. */
    public function installerToken(): ?string
    {
        return $this->loadInstallerToken();
    }

    /** The running token, or a new one when none exists or it has expired. */
    public function ensureInstallerToken(): ?string
    {
        return $this->loadInstallerToken() ?? $this->rotateInstallerToken();
    }

    /** A new token; the old one stops working at once. Null when var/ is not writable. */
    public function rotateInstallerToken(): ?string
    {
        $path = $this->kernel->getProjectDir() . '/var/setup-token';
        $token = bin2hex(random_bytes(32));
        if (@file_put_contents($path, $token, LOCK_EX) === false) {
            return null;
        }
        @chmod($path, 0640);
        @touch($path);

        return $token;
    }

    /** When the running token expires (the file's age plus INSTALLER_TOKEN_DAYS); null without a running token. */
    public function installerTokenExpiresAt(): ?\DateTimeImmutable
    {
        $mtime = $this->installerTokenWrittenAt();

        return $this->loadInstallerToken() === null || $mtime === null
            ? null
            : (new \DateTimeImmutable('@' . $mtime))->modify('+' . self::INSTALLER_TOKEN_DAYS . ' days');
    }

    private function installerTokenWrittenAt(): ?int
    {
        $mtime = @filemtime($this->kernel->getProjectDir() . '/var/setup-token');

        return $mtime === false ? null : $mtime;
    }

    /**
     * Every use of the token that opens a data-changing action is audit-logged (once per request).
     * The database may be what is broken, so a failing audit write never blocks the recovery:
     * the application log gets the line in any case.
     */
    private function recordTokenUse(Request $request): void
    {
        if ($this->tokenUseLoggedFor === $request) {
            return;
        }
        $this->tokenUseLoggedFor = $request;
        $this->logger?->warning('quick_fix.token_used', ['path' => $request->getPathInfo()]);
        try {
            $this->auditLogger?->logCustom(
                action: 'quick_fix.token_used',
                entityType: 'SystemSettings',
                description: 'Quick-Fix installer token used: ' . $request->getPathInfo(),
                userName: 'installer-token',
            );
        } catch (\Throwable) {
            // see above
        }
    }

    /** Whether the request carries the running installer token (no side effect). */
    public function hasValidToken(Request $request): bool
    {
        return $this->tokenMatches($request);
    }

    private function requireInstallerToken(): bool
    {
        return (bool) $this->readSetting('require_installer_token', false);
    }

    private function allowInDevOnly(): bool
    {
        return (bool) $this->readSetting('allow_in_dev_only', false);
    }

    /** @return list<string> */
    private function ipAllowlist(): array
    {
        $raw = $this->readSetting('ip_allowlist', '');
        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw)));
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    private function tokenMatches(Request $request): bool
    {
        $expected = $this->loadInstallerToken();
        if ($expected === null) {
            return false;
        }
        $supplied = (string) ($request->headers->get(self::TOKEN_HEADER)
            ?? $request->query->get('token')
            ?? $request->cookies->get('quick_fix_token', ''));
        if ($supplied === '') {
            return false;
        }
        if (!hash_equals($expected, $supplied)) {
            $this->logger?->warning('quick_fix.token_rejected', ['path' => $request->getPathInfo()]);

            return false;
        }

        return true;
    }

    private function loadInstallerToken(): ?string
    {
        $path = $this->kernel->getProjectDir() . '/var/setup-token';
        if (!is_readable($path)) {
            return null;
        }
        $contents = trim((string) @file_get_contents($path));
        $writtenAt = $this->installerTokenWrittenAt();
        if ($contents === '' || ($writtenAt !== null && $writtenAt + self::INSTALLER_TOKEN_DAYS * 86400 < time())) {
            return null;
        }

        return $contents;
    }

    private function readSetting(string $key, mixed $default): mixed
    {
        // The settings table itself may not exist on a freshly-broken schema.
        // Failing-closed to defaults keeps the guard usable.
        try {
            return $this->settings->getSetting('quick_fix', $key, $default);
        } catch (\Throwable $e) {
            $this->logger?->warning('Quick-Fix setting unavailable: {msg}', ['msg' => $e->getMessage()]);
            return $default;
        }
    }
}
