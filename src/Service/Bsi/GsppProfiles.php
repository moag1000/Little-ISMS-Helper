<?php

declare(strict_types=1);

namespace App\Service\Bsi;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Profiles of the BSI Grundschutz++ catalogue (supply chain, DIVA, WLAN, web server): each one is a selection of
 * Grundschutz++ requirements, stored as their readable IDs in profiles.json (build_gspp_profiles.py, same library
 * commit as the catalogue). The requirement list filters by them; nothing is copied into the database.
 */
class GsppProfiles
{
    private const FILE = 'fixtures/library/catalogues/bsi-grundschutz-plusplus/profiles.json';

    /** @var array<string, array{title: string, requirements: list<string>}>|null */
    private ?array $profiles = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return array<string, array{title: string, requirements: list<string>}> key → profile */
    public function all(): array
    {
        if ($this->profiles === null) {
            $data = json_decode((string) file_get_contents($this->projectDir . '/' . self::FILE), true, 512, JSON_THROW_ON_ERROR);
            $this->profiles = is_array($data['profiles'] ?? null) ? $data['profiles'] : [];
        }

        return $this->profiles;
    }

    /** @return list<string>|null readable requirement IDs, null for an unknown profile */
    public function requirementIds(string $key): ?array
    {
        return $this->all()[$key]['requirements'] ?? null;
    }
}
