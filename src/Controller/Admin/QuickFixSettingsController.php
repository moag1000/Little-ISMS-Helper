<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\SystemSettingsRepository;
use App\Service\AuditLogger;
use App\Http\PublicUrlGenerator;
use App\Service\QuickFixGuard;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin-UI for the four `quick_fix.*` settings that govern the public
 * fallback page shown on schema-mismatch errors.
 *
 * Defaults match Docker self-hosting (open access, fallback enabled).
 * Operators of audit-critical Composer-deployments tighten via this UI:
 * require installer-token / dev-only / IP-allowlist.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/quick-fix-settings')]
#[IsGranted('ROLE_ADMIN')]
class QuickFixSettingsController extends AbstractController
{
    private const string CATEGORY = 'quick_fix';

    public function __construct(
        private readonly SystemSettingsRepository $systemSettings,
        private readonly AuditLogger $auditLogger,
        private readonly QuickFixGuard $guard,
        private readonly PublicUrlGenerator $publicUrls,
    ) {
    }

    #[Route('', name: 'app_admin_quick_fix_settings', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        #[CurrentUser] User $user,
    ): Response {
        $current = [
            'fallback_ui_enabled' => (bool) $this->systemSettings->getSetting(self::CATEGORY, 'fallback_ui_enabled', true),
            'require_installer_token' => (bool) $this->systemSettings->getSetting(self::CATEGORY, 'require_installer_token', false),
            'allow_in_dev_only' => (bool) $this->systemSettings->getSetting(self::CATEGORY, 'allow_in_dev_only', false),
            'ip_allowlist' => (string) $this->systemSettings->getSetting(self::CATEGORY, 'ip_allowlist', ''),
            'auto_update' => (bool) $this->systemSettings->getSetting(self::CATEGORY, 'auto_update', true),
        ];

        if ($request->isMethod('POST')) {
            $this->denyAccessUnlessGranted(\App\Security\Voter\TenantScopedAdminVoter::ADMIN_GLOBAL_OP);
            if (!$this->isCsrfTokenValid('quick_fix_settings', (string) $request->request->get('_token', ''))) {
                $this->addFlash('danger', 'quick_fix.settings.csrf_invalid');
                return $this->redirectToRoute('app_admin_quick_fix_settings');
            }

            $new = [
                'fallback_ui_enabled' => $request->request->getBoolean('fallback_ui_enabled'),
                'require_installer_token' => $request->request->getBoolean('require_installer_token'),
                'allow_in_dev_only' => $request->request->getBoolean('allow_in_dev_only'),
                'ip_allowlist' => trim((string) $request->request->get('ip_allowlist', '')),
                'auto_update' => $request->request->getBoolean('auto_update'),
            ];

            // Reject malformed allowlist entries up front: an invalid value
            // (e.g. a typo'd CIDR) silently locks the Quick-Fix UI for everyone
            // because QuickFixGuard fails closed. Re-render with the submitted
            // input so the operator can fix it without losing their changes.
            $invalid = self::invalidIpAllowlistEntries($new['ip_allowlist']);
            if ($invalid !== []) {
                $this->addFlash('danger', 'quick_fix.settings.ip_allowlist_invalid');

                return $this->render('admin/quick_fix_settings/edit.html.twig', [
                    'current' => $new,
                    'ip_allowlist_invalid' => $invalid,
                ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $updatedBy = $user->getUserIdentifier();

            foreach ($new as $key => $value) {
                $this->systemSettings->setSetting(
                    category: self::CATEGORY,
                    key: $key,
                    value: $value,
                    updatedBy: $updatedBy,
                );
            }

            $this->auditLogger->logUpdate(
                entityType: 'SystemSettings',
                entityId: null,
                oldValues: $current,
                newValues: $new,
                description: 'Quick-Fix Fallback-UI Settings aktualisiert',
            );

            $this->addFlash('success', 'quick_fix.settings.saved');
            return $this->redirectToRoute('app_admin_quick_fix_settings');
        }

        return $this->render('admin/quick_fix_settings/edit.html.twig', [
            'current' => $current,
            'quick_fix_link' => $this->quickFixLink(),
            'quick_fix_token_expires_at' => $this->isGranted('ROLE_SUPER_ADMIN') ? $this->guard->installerTokenExpiresAt() : null,
        ]);
    }

    /**
     * S33: applying migrations needs a super admin login or the installer token. When a
     * deploy breaks the login, the link with token is the way in without a shell — the
     * super admin keeps it before the deploy. Creates `var/setup-token` when it is missing.
     */
    #[Route('/token', name: 'app_admin_quick_fix_token', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    #[IsCsrfTokenValid('quick_fix_token')]
    public function createToken(): Response
    {
        if ($this->guard->ensureInstallerToken() === null) {
            $this->addFlash('danger', 'quick_fix.settings.token.write_failed');
        } else {
            $this->auditLogger->logCustom(
                'quick_fix.installer_token_created',
                'SystemSettings',
                null,
                null,
                null,
                'Quick-Fix installer token created',
            );
        }

        return $this->redirectToRoute('app_admin_quick_fix_settings');
    }

    /**
     * Z-09: a new installer token replaces the running one at once (a link that leaked or an
     * employee who left); every rotation is audit-logged.
     */
    #[Route('/token/rotate', name: 'app_admin_quick_fix_token_rotate', methods: ['POST'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    #[IsCsrfTokenValid('quick_fix_token')]
    public function rotateToken(): Response
    {
        if ($this->guard->rotateInstallerToken() === null) {
            $this->addFlash('danger', 'quick_fix.settings.token.write_failed');
        } else {
            $this->auditLogger->logCustom(
                'quick_fix.installer_token_rotated',
                'SystemSettings',
                null,
                null,
                null,
                'Quick-Fix installer token rotated',
            );
        }

        return $this->redirectToRoute('app_admin_quick_fix_settings');
    }

    /** The Quick-Fix URL with the installer token, for the super admin only; null without token file. */
    private function quickFixLink(): ?string
    {
        if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
            return null;
        }
        $token = $this->guard->installerToken();

        return $token === null ? null : $this->publicUrls->generate('app_quick_fix_index', ['token' => $token]);
    }

    /**
     * Returns the comma-separated allowlist entries that are neither a valid
     * exact IP (v4/v6) nor a valid CIDR range — exactly what
     * {@see \Symfony\Component\HttpFoundation\IpUtils::checkIp()} can match.
     *
     * @return list<string>
     */
    public static function invalidIpAllowlistEntries(string $raw): array
    {
        $invalid = [];
        foreach (explode(',', $raw) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }

            if (!str_contains($entry, '/')) {
                if (filter_var($entry, FILTER_VALIDATE_IP) === false) {
                    $invalid[] = $entry;
                }
                continue;
            }

            // CIDR: "<ip>/<prefix>" — validate both halves.
            [$ip, $prefix] = explode('/', $entry, 2);
            $isIpv6 = str_contains($ip, ':');
            $maxPrefix = $isIpv6 ? 128 : 32;
            if (
                filter_var($ip, FILTER_VALIDATE_IP) === false
                || $prefix === ''
                || !ctype_digit($prefix)
                || (int) $prefix > $maxPrefix
            ) {
                $invalid[] = $entry;
            }
        }

        return $invalid;
    }
}
