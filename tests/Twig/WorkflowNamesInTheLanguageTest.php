<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\WorkflowStepLabelExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Yaml\Yaml;

/** #1661: names and steps of the regulatory chains reach the page in the language of the person, not as English config text. */
final class WorkflowNamesInTheLanguageTest extends KernelTestCase
{
    #[Test]
    public function everyTitleAndStepOfTheRegulatoryChainsHasAGermanWord(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(WorkflowStepLabelExtension::class);
        $missing = [];
        foreach (glob(dirname(__DIR__, 2) . '/config/workflows/regulatory/*.yaml') ?: [] as $file) {
            $titles = [];
            $steps = [];
            $walk = static function (mixed $node) use (&$walk, &$titles, &$steps): void {
                if (!is_array($node)) {
                    return;
                }
                if (isset($node['regulatory_metadata']['title'])) {
                    $titles[] = (string) $node['regulatory_metadata']['title'];
                }
                foreach ($node['steps'] ?? [] as $step) {
                    if (is_array($step) && isset($step['name'])) {
                        $steps[] = (string) $step['name'];
                    }
                }
                foreach ($node as $child) {
                    $walk($child);
                }
            };
            $walk(Yaml::parseFile($file));

            self::getContainer()->get(LocaleSwitcher::class)->runWithLocale('de', function () use ($extension, $titles, $steps, $file, &$missing): void {
                foreach ($titles as $title) {
                    if ($extension->name($title) === $title) {
                        $missing[] = basename($file) . ': ' . $title;
                    }
                }
                foreach ($steps as $step) {
                    if ($extension->label($step) === $step) {
                        $missing[] = basename($file) . ': ' . $step;
                    }
                }
            });
        }

        self::assertSame([], $missing);
    }

    /** The sentences under a workflow and its steps read German in German, and as written in English. */
    #[Test]
    public function everyDescriptionOfTheRegulatoryChainsHasAGermanSentence(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(WorkflowStepLabelExtension::class);
        $texts = [];
        $walk = static function (mixed $node) use (&$walk, &$texts): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $child) {
                if ($key === 'description' && is_string($child)) {
                    $texts[$child] = true;
                }
                $walk($child);
            }
        };
        foreach (glob(dirname(__DIR__, 2) . '/config/workflows/regulatory/*.yaml') ?: [] as $file) {
            $walk(Yaml::parseFile($file));
        }
        self::assertNotSame([], $texts);

        $switcher = self::getContainer()->get(LocaleSwitcher::class);
        $missing = [];
        $switcher->runWithLocale('de', function () use ($extension, $texts, &$missing): void {
            foreach (array_keys($texts) as $text) {
                if ($extension->text($text) === $text) {
                    $missing[] = $text;
                }
            }
        });
        self::assertSame([], $missing);

        $switcher->runWithLocale('en', function () use ($extension, $texts): void {
            foreach (array_keys($texts) as $text) {
                self::assertSame($text, $extension->text($text));
            }
        });
    }

    #[Test]
    public function anOwnWorkflowKeepsItsName(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(WorkflowStepLabelExtension::class);

        self::assertSame('Mein eigener Ablauf', $extension->name('Mein eigener Ablauf'));
        self::assertSame('Prüfung vor Ort', $extension->label('Prüfung vor Ort'));
        self::assertSame('Eigene Beschreibung', $extension->text('Eigene Beschreibung'));
    }
}
