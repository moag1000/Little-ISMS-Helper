<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Every lifecycle step a status menu offers has words in German and English: the menu
 * (LifecycleController::allowedTransitions → lifecycle_dropdown_controller.js) otherwise spells the
 * key out ("Cancel From Draft"). Reads the transitions from every workflow file, no hand list.
 */
final class TransitionLabelsTest extends KernelTestCase
{
    #[Test]
    public function everyTransitionHasALabelInGermanAndEnglish(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);

        $names = [];
        foreach (glob(dirname(__DIR__, 2) . '/config/workflows/*.yaml') ?: [] as $file) {
            $workflows = Yaml::parseFile($file)['framework']['workflows'] ?? [];
            foreach ($workflows as $workflow => $config) {
                foreach (array_keys($config['transitions'] ?? []) as $name) {
                    $names[(string) $name][] = $workflow;
                }
            }
        }
        self::assertNotEmpty($names, 'no workflow transitions found');

        $missing = [];
        foreach (['de', 'en'] as $locale) {
            // The locale's own catalogue: a fallback language would hide a missing German word.
            $catalogue = $translator->getCatalogue($locale);
            foreach ($names as $name => $workflows) {
                $key = 'lifecycle.transition.' . $name;
                if (!$catalogue->defines($key, 'lifecycle')) {
                    $missing[] = sprintf('%s %s (%s)', $locale, $key, implode(', ', array_unique($workflows)));
                }
            }
        }
        self::assertSame([], $missing, "Status menu entries without words:\n" . implode("\n", $missing));
    }
}
