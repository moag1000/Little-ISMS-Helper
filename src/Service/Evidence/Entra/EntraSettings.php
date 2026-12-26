<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

use App\Entity\Tenant;
use App\Service\Sso\SsoSecretEncryption;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Setup of the one retrieval adapter (roadmap 7): Microsoft Entra ID. Off by default, per organisation, in
 * Tenant.settings['entra'] — a SWITCH block, so an organisation restore never brings it in. The client secret is
 * stored encrypted (AEAD, like the other secrets) and is never shown again; the app registration needs the read-only
 * application permission AuditLog.Read.All and nothing else.
 */
class EntraSettings
{
    private const string KEY = \App\Tenant\TenantSettingKeys::ENTRA;

    /**
     * The statements the adapter can deliver, each for its own control and each with the one read-only permission it
     * needs (only the statements with a control are fetched, so an organisation grants no more than it uses).
     * check => [settings field, application permission]
     */
    public const array CHECKS = [
        'mfa' => ['control_id', 'AuditLog.Read.All'],
        'conditional_access' => ['ca_control_id', 'Policy.Read.All'],
        'privileged_roles' => ['roles_control_id', 'RoleManagement.Read.Directory'],
    ];

    public function __construct(
        private readonly SsoSecretEncryption $encryption,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{enabled: bool, directory_id: string, client_id: string, has_secret: bool, control_id: string,
     *               ca_control_id: string, roles_control_id: string, last_run_at: ?string, last_error: ?string}
     */
    public function get(Tenant $tenant): array
    {
        $raw = (array) (($tenant->getSettings() ?? [])[self::KEY] ?? []);

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'directory_id' => (string) ($raw['directory_id'] ?? ''),
            'client_id' => (string) ($raw['client_id'] ?? ''),
            'has_secret' => (string) ($raw['client_secret'] ?? '') !== '',
            'control_id' => (string) ($raw['control_id'] ?? ''),
            'ca_control_id' => (string) ($raw['ca_control_id'] ?? ''),
            'roles_control_id' => (string) ($raw['roles_control_id'] ?? ''),
            'last_run_at' => is_string($raw['last_run_at'] ?? null) ? $raw['last_run_at'] : null,
            'last_error' => is_string($raw['last_error'] ?? null) ? $raw['last_error'] : null,
        ];
    }

    /** Ready to fetch: switched on and every credential present. */
    public function isReady(Tenant $tenant): bool
    {
        $cfg = $this->get($tenant);

        return $cfg['enabled'] && $cfg['directory_id'] !== '' && $cfg['client_id'] !== '' && $cfg['has_secret'] && $this->controlIds($tenant) !== [];
    }

    /** @return array<string, string> check => control id, only the checks that have a control */
    public function controlIds(Tenant $tenant): array
    {
        $cfg = $this->get($tenant);
        $ids = [];
        foreach (self::CHECKS as $check => [$field]) {
            if ($cfg[$field] !== '') {
                $ids[$check] = $cfg[$field];
            }
        }

        return $ids;
    }

    public static function isGuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * The one write path of the admin page. A new secret replaces the old one; an empty field keeps it.
     *
     * @return array<string, mixed> stored values without the secret, for the audit log
     */
    public function save(
        Tenant $tenant,
        bool $enabled,
        string $directoryId,
        string $clientId,
        #[\SensitiveParameter] ?string $clientSecret,
        bool $clearSecret,
        string $controlId,
        string $caControlId = '',
        string $rolesControlId = '',
    ): array {
        $settings = $tenant->getSettings() ?? [];
        $old = (array) ($settings[self::KEY] ?? []);
        $secret = $clearSecret ? '' : (($clientSecret !== null && $clientSecret !== '')
            ? (string) $this->encryption->encrypt($clientSecret)
            : (string) ($old['client_secret'] ?? ''));
        $new = [
            'enabled' => $enabled,
            'directory_id' => strtolower($directoryId),
            'client_id' => strtolower($clientId),
            'client_secret' => $secret,
            'control_id' => $controlId,
            'ca_control_id' => $caControlId,
            'roles_control_id' => $rolesControlId,
            'last_run_at' => $old['last_run_at'] ?? null,
            'last_error' => $old['last_error'] ?? null,
        ];
        $settings[self::KEY] = $new;
        $tenant->setSettings($settings);
        $this->entityManager->flush();
        unset($new['client_secret']);

        return $new + ['secret_changed' => $clearSecret || ($clientSecret !== null && $clientSecret !== '')];
    }

    public function recordRun(Tenant $tenant, ?string $error): void
    {
        $settings = $tenant->getSettings() ?? [];
        $block = (array) ($settings[self::KEY] ?? []);
        $block['last_run_at'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $block['last_error'] = $error;
        $settings[self::KEY] = $block;
        $tenant->setSettings($settings);
        $this->entityManager->flush();
    }

    /** The decrypted secret, for the token request only. */
    public function secret(Tenant $tenant): string
    {
        $raw = (array) (($tenant->getSettings() ?? [])[self::KEY] ?? []);

        return (string) $this->encryption->decrypt((string) ($raw['client_secret'] ?? ''));
    }
}
