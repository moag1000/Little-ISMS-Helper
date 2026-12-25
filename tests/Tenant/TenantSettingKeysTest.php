<?php

declare(strict_types=1);

namespace App\Tests\Tenant;

use App\Tenant\TenantSettingKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TenantSettingKeysTest extends TestCase
{
    #[Test]
    public function restoreKeepsEverySwitchLiveAndTakesOnlyDataFromTheFile(): void
    {
        $live = [
            'ai' => ['mode' => 'local'],
            'mcp' => ['enabled' => false],
            'location_map' => ['enabled' => false],
            'mris' => ['kpis_enabled' => true],
        ];
        $file = [
            'ai' => ['mode' => 'external'],
            'mcp' => ['enabled' => true, 'write' => true, 'oauth' => true],
            'location_map' => ['enabled' => true, 'endpoint' => 'https://evil.example'],
            'mris' => ['kpis_enabled' => false],
            'organisation' => ['employee_count' => 12],
            'unknown_future_switch' => ['enabled' => true],
            'org' => ['is_gdpr_subject' => true],
        ];

        $result = TenantSettingKeys::forRestore($file, $live);

        self::assertSame($live['ai'], $result['ai']);
        self::assertSame($live['mcp'], $result['mcp']);
        self::assertSame($live['location_map'], $result['location_map']);
        self::assertSame(['kpis_enabled' => false], $result['mris']);
        self::assertSame(['employee_count' => 12], $result['organisation']);
        self::assertArrayNotHasKey('unknown_future_switch', $result);
        // S47: the GDPR flag lives only in the tenant policy settings, never in a restored settings bag.
        self::assertArrayNotHasKey('org', $result);
    }

    #[Test]
    public function aNewOrganisationGetsNoSwitchFromTheFile(): void
    {
        $result = TenantSettingKeys::forRestore(['mcp' => ['enabled' => true, 'write' => true], 'ai' => ['mode' => 'external']], null);

        self::assertSame([], $result);
    }

    #[Test]
    public function switchesAndDataDoNotOverlap(): void
    {
        self::assertSame([], array_intersect(TenantSettingKeys::SWITCHES, TenantSettingKeys::DATA));
    }

    #[Test]
    public function restoreKeepsOnlyKnownSubKeysOfTheDataBlocks(): void
    {
        $result = TenantSettingKeys::forRestore([
            'organisation' => ['employee_count' => 12, 'evil' => 'x', 'selected_modules' => ['a', 'b'], 'description' => ['nested' => ['deep']]],
            'mris' => ['kpis_enabled' => false, 'manual_kpis' => ['sbom_coverage' => 5.0], 'junk' => 1],
        ], null);

        self::assertSame(['employee_count' => 12, 'selected_modules' => ['a', 'b']], $result['organisation']);
        self::assertSame(['kpis_enabled' => false, 'manual_kpis' => ['sbom_coverage' => 5.0]], $result['mris']);
    }
}
