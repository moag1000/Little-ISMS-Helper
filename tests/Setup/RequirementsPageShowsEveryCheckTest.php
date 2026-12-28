<?php

declare(strict_types=1);

namespace App\Tests\Setup;

use App\Service\SystemRequirementsChecker;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * #1743: the summary counted eight checks, the page listed seven, and the welcome page named another PHP version than
 * the check demands. A check that fails without a row leaves the person without a hint what to fix.
 */
final class RequirementsPageShowsEveryCheckTest extends KernelTestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    #[Test]
    public function everyCheckHasARowOnTheRequirementsPage(): void
    {
        self::bootKernel();
        $results = self::getContainer()->get(SystemRequirementsChecker::class)->checkAll();
        $template = (string) file_get_contents($this->root() . '/templates/setup/step1_requirements.html.twig');

        foreach (array_keys($results) as $check) {
            if ($check === 'overall') {
                continue;
            }
            self::assertStringContainsString('results.' . $check . '.status', $template, 'the check "' . $check . '" has no row');
        }
    }

    #[Test]
    public function theWelcomePageNamesTheVersionTheCheckDemands(): void
    {
        $required = (string) Yaml::parseFile($this->root() . '/config/modules.yaml')['requirements']['php']['version'];
        [$major, $minor] = explode('.', $required);
        $version = $major . '.' . $minor;

        foreach (['de', 'en'] as $locale) {
            $texts = Yaml::parseFile($this->root() . '/translations/setup.' . $locale . '.yaml');
            $found = array_merge(
                [$texts['setup']['welcome']['requirements']['php'] ?? ''],
                [$texts['setup']['duration_requirements']['php_extensions'] ?? ''],
            );
            foreach ($found as $text) {
                self::assertStringContainsString('PHP ' . $version, (string) $text, $locale . ': ' . $text);
            }
        }
    }
}
