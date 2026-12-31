<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\EventSubscriber\AuditLogSubscriber;
use App\Twig\AuditActionLabelExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** #1661: the history names the record type in words ("Krisenteam"), not as a class name ("CrisisTeam#4"). */
final class AuditEntityLabelTest extends KernelTestCase
{
    #[Test]
    public function everyAuditedRecordTypeHasAWordInBothLanguages(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $extension = new AuditActionLabelExtension($translator);
        foreach (['de', 'en'] as $locale) {
            $translator->setLocale($locale);
            foreach (AuditLogSubscriber::AUDITED_ENTITIES as $type) {
                $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $type));
                self::assertTrue(
                    $translator->getCatalogue($locale)->has('audit_log.entity_label.' . $snake, 'audit_log'),
                    $type . ' has no text in ' . $locale . ' (audit_log.entity_label.' . $snake . ')',
                );
                self::assertNotSame('', $extension->entityLabel($type));
            }
        }
        $translator->setLocale('de');
        self::assertSame('Rolle', $extension->entityLabel('Role'), 'the system role repair writes entries of type Role (#1768)');
        self::assertSame('Krisenteam', $extension->entityLabel('CrisisTeam'));
        $translator->setLocale('en');
        self::assertSame('Crisis team', $extension->entityLabel('CrisisTeam'));
        self::assertSame('Some new thing', $extension->entityLabel('SomeNewThing'), 'an unlisted type is split into words');
    }

    /** #1661: the detail page of an entry had "Titel", "Untertitel", "Old Values" as texts in the German file. */
    #[Test]
    public function theDetailPageTextsAreWordsOfEachLanguageNotPlaceholders(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        foreach (['title', 'detail.subtitle', 'entry', 'changes', 'old_values', 'new_values'] as $key) {
            $de = $translator->trans('audit_log.' . $key, ['%id%' => 7], 'audit_log', 'de');
            $en = $translator->trans('audit_log.' . $key, ['%id%' => 7], 'audit_log', 'en');
            self::assertNotSame($de, $en, $key . ' reads the same in both languages');
            self::assertNotContains($de, ['Titel', 'Untertitel', 'Entry', 'Changes', 'Old Values', 'New Values'], $key);
        }
        self::assertStringContainsString('7', $translator->trans('audit_log.entry', ['%id%' => 7], 'audit_log', 'de'), 'the entry number is shown');
        self::assertSame('1 Eintrag', $translator->trans('entity_history.entry_count', ['%count%' => 1], 'messages', 'de'));
        self::assertSame('3 Einträge', $translator->trans('entity_history.entry_count', ['%count%' => 3], 'messages', 'de'));
    }

    /** #1661: an action code written in the source reads as words in both languages, not as `Schema · migrate · failed`. */
    #[Test]
    public function everyActionCodeWrittenInTheSourceHasAWordInBothLanguages(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $codes = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src')) as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            if (preg_match_all("/logCustom\\(\\s*'([a-z0-9_.]+[a-z0-9_])'/", (string) file_get_contents($file->getPathname()), $m) > 0) {
                array_push($codes, ...$m[1]);
            }
        }
        self::assertNotSame([], $codes, 'the scan found no codes');
        foreach (['de', 'en'] as $locale) {
            foreach (array_unique($codes) as $code) {
                self::assertTrue(
                    $translator->getCatalogue($locale)->has('audit_log.action_label.' . strtolower(str_replace('.', '_', $code)), 'audit_log'),
                    $code . ' has no text in ' . $locale,
                );
            }
        }
    }
}
