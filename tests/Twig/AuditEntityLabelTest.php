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
        self::assertSame('Krisenteam', $extension->entityLabel('CrisisTeam'));
        $translator->setLocale('en');
        self::assertSame('Crisis team', $extension->entityLabel('CrisisTeam'));
        self::assertSame('Some new thing', $extension->entityLabel('SomeNewThing'), 'an unlisted type is split into words');
    }
}
