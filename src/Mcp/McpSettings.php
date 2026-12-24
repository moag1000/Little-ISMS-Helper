<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Opt-in of an organisation for the assistant connection (MCP). Off by
 * default: an admin switches it on under Admin > Einstellungen > KI. While
 * it is off, /mcp answers every token of the organisation with 403.
 * Writing (save_record) is a second switch, off by default (S47), once the
 * connection is on; it still needs a token that may write.
 * Stored in Tenant.settings['mcp'].
 */
class McpSettings
{
    private const string TENANT_KEY = \App\Tenant\TenantSettingKeys::MCP;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function isEnabled(Tenant $tenant): bool
    {
        return ($this->settings($tenant)['enabled'] ?? false) === true;
    }

    public function isWriteEnabled(Tenant $tenant): bool
    {
        return $this->isEnabled($tenant) && ($this->settings($tenant)['write'] ?? false) === true;
    }

    /**
     * OAuth connections (claude.ai custom connector) are a second opt-in on top of the connection
     * itself: off by default, because the app registers itself anonymously and the person
     * consents on a page of this instance.
     */
    public function isOauthEnabled(Tenant $tenant): bool
    {
        return $this->isEnabled($tenant) && ($this->settings($tenant)['oauth'] ?? false) === true;
    }

    /** The one write path of the admin page: all three switches in one flush (no half-saved state). */
    public function save(Tenant $tenant, bool $enabled, bool $write, bool $oauth): void
    {
        $this->store($tenant, ['enabled' => $enabled, 'write' => $enabled && $write, 'oauth' => $enabled && $oauth]);
    }

    public function setOauthEnabled(Tenant $tenant, bool $enabled): void
    {
        $this->store($tenant, ['oauth' => $enabled]);
    }

    public function setEnabled(Tenant $tenant, bool $enabled): void
    {
        $this->store($tenant, ['enabled' => $enabled]);
    }

    public function setWriteEnabled(Tenant $tenant, bool $write): void
    {
        $this->store($tenant, ['write' => $write]);
    }

    /** @return array<string, mixed> */
    private function settings(Tenant $tenant): array
    {
        return (array) (($tenant->getSettings() ?? [])[self::TENANT_KEY] ?? []);
    }

    /** @param array<string, bool> $values */
    private function store(Tenant $tenant, array $values): void
    {
        $settings = $tenant->getSettings() ?? [];
        $settings[self::TENANT_KEY] = $values + $this->settings($tenant);
        $tenant->setSettings($settings);
        $this->entityManager->flush();
    }
}
