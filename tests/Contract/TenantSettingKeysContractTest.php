<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Tenant\TenantSettingKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S42 (N10-03): every top-level key of Tenant.settings that the code reads or writes is
 * classified in {@see TenantSettingKeys} (switch = stays live in an organisation restore,
 * data = taken from the file). The keys find themselves: the test reads `src/` for the variable
 * that holds `$tenant->getSettings()` and for the `TENANT_KEY`/`SETTINGS_KEY` constants. A new
 * key fails here until someone decides whether a backup file may set it.
 */
final class TenantSettingKeysContractTest extends TestCase
{
    #[Test]
    public function everySettingsKeyInSourceIsClassified(): void
    {
        $found = [];
        $written = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getFilename(), 'TenantSettingKeys.php')) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (!str_contains($code, 'getSettings()')) {
                continue;
            }
            $constants = $this->constantValues($code);
            if (str_contains($code, 'setSettings(')) {
                foreach (TenantSettingKeys::all() as $candidate) {
                    $name = array_search($candidate, $constants, true);
                    if (preg_match('/\[\s*\'' . $candidate . '\'\s*\]/', $code) === 1
                        || ($name !== false && preg_match('/\[\s*(?:self|static)::' . $name . '\s*\]/', $code) === 1)
                        || preg_match('/\[\s*\\?(?:App\\Tenant\\)?TenantSettingKeys::' . strtoupper($candidate) . '\s*\]/', $code) === 1) {
                        $written[$candidate] = true;
                    }
                }
            }
            $rel = substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1);
            foreach ($this->keysIn($code, $constants) as $key) {
                $found[$key][] = $rel;
            }
        }

        self::assertNotEmpty($found, 'The discovery found no Tenant.settings key at all — the regex is broken.');
        foreach (array_keys($found) as $key) {
            self::assertContains(
                $key,
                TenantSettingKeys::all(),
                sprintf("Tenant.settings['%s'] (%s) is not in TenantSettingKeys::SWITCHES or ::DATA — decide whether a restore file may set it.", $key, implode(', ', $found[$key])),
            );
        }
        // S47 (F-01): a key somebody reads must have a writer — `org.is_gdpr_subject` was read from
        // Tenant.settings for months while the UI wrote another store.
        foreach (TenantSettingKeys::all() as $key) {
            self::assertArrayHasKey($key, $written, sprintf("Tenant.settings['%s'] is classified but no file that calls setSettings() writes it — a reader without a writer (second store?).", $key));
        }
        // Every classified key is used somewhere (no stale entry).
        foreach (TenantSettingKeys::all() as $key) {
            self::assertArrayHasKey($key, $found, sprintf("TenantSettingKeys lists '%s' but nothing reads or writes it.", $key));
        }
    }

    /** @return array<string, string> constant name → literal value */
    private function constantValues(string $code): array
    {
        $values = [];
        if (preg_match_all('/const\s+(?:string\s+)?(\w+)\s*=\s*(?:\'(\w+)\'|\\\\?App\\\\Tenant\\\\TenantSettingKeys::(\w+))\s*;/', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $values[$row[1]] = $row[2] !== '' ? $row[2] : strtolower((string) ($row[3] ?? ''));
            }
        }

        return $values;
    }

    /**
     * @param array<string, string> $constants
     * @return list<string>
     */
    private function keysIn(string $code, array $constants): array
    {
        $keys = [];
        // Direct: $tenant->getSettings() ?? [])['key'] / [self::KEY]
        if (preg_match_all('/getSettings\(\)\s*(?:\?\?\s*\[\])?\)?\s*\[\s*(?:\'(\w+)\'|(?:self|\w+)::(\w+))\s*\]/', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $keys[] = $row[1] !== '' ? $row[1] : $this->resolve($row[2], $constants);
            }
        }
        // Variable assigned from getSettings(): $settings['key'] / $settings[self::KEY]
        if (preg_match_all('/\$(\w+)\s*=\s*\$\w+(?:\?)?->getSettings\(\)/', $code, $vars)) {
            foreach (array_unique($vars[1]) as $var) {
                if (preg_match_all('/\$' . $var . '\s*\[\s*(?:\'(\w+)\'|(?:self|\w+)::(\w+))\s*\]/', $code, $m, PREG_SET_ORDER)) {
                    foreach ($m as $row) {
                        $keys[] = $row[1] !== '' ? $row[1] : $this->resolve($row[2], $constants);
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($keys, static fn (string $k): bool => $k !== '')));
    }

    /** @param array<string, string> $constants */
    private function resolve(string $name, array $constants): string
    {
        if (isset($constants[$name])) {
            return $constants[$name];
        }
        // OnlineGeocoder::SETTINGS_KEY used from another file.
        return match ($name) {
            'SETTINGS_KEY' => TenantSettingKeys::LOCATION_MAP,
            default => '',
        };
    }
}
