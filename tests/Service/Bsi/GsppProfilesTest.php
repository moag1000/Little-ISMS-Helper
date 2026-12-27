<?php

declare(strict_types=1);

namespace App\Tests\Service\Bsi;

use App\Service\Bsi\GsppProfiles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** profiles.json must follow the catalogue: same library commit, every ID is a Grundschutz++ requirement. */
final class GsppProfilesTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../fixtures/library/catalogues/bsi-grundschutz-plusplus/';

    #[Test]
    public function every_profile_requirement_exists_in_the_catalogue_of_the_same_commit(): void
    {
        $catalogue = json_decode((string) file_get_contents(self::DIR . 'catalogue.json'), true, 512, JSON_THROW_ON_ERROR);
        $raw = json_decode((string) file_get_contents(self::DIR . 'profiles.json'), true, 512, JSON_THROW_ON_ERROR);
        $known = array_column($catalogue['requirements'], 'id');

        self::assertSame($catalogue['source']['commit'], $raw['source']['commit'], 'run build_gspp_profiles.py after the catalogue');
        $profiles = (new GsppProfiles(dirname(self::DIR, 4)))->all();
        self::assertSame(['lieferkette', 'diva', 'wlan_enterprise', 'wlan_personal', 'webserver'], array_keys($profiles));
        foreach ($profiles as $key => $profile) {
            self::assertNotSame([], $profile['requirements'], $key);
            self::assertSame([], array_values(array_diff($profile['requirements'], $known)), $key . ' names unknown requirements');
        }
    }

    #[Test]
    public function unknown_profile_has_no_requirement_list(): void
    {
        self::assertNull((new GsppProfiles(dirname(self::DIR, 4)))->requirementIds('nope'));
    }
}
