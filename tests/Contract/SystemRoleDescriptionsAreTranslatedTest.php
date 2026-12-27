<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The seed stores one English description per system role; the role pages show a translation instead. A role
 * seeded later without a translation would silently show English text in the German interface again.
 */
final class SystemRoleDescriptionsAreTranslatedTest extends TestCase
{
    #[Test]
    public function everySeededSystemRoleHasAGermanAndAnEnglishDescription(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Command/SetupPermissionsCommand.php');
        self::assertGreaterThan(5, preg_match_all("/'(ROLE_[A-Z_]+)' => \[\s*'description'/", $source, $m), 'seed roles not found');

        foreach (['de', 'en'] as $locale) {
            $file = Yaml::parseFile(__DIR__ . "/../../translations/role_management.$locale.yaml");
            $texts = $file['role_management']['description']['system'] ?? [];
            foreach ($m[1] as $role) {
                self::assertNotEmpty($texts[$role] ?? null, "$role has no $locale description in role_management.$locale.yaml");
            }
        }
    }
}
