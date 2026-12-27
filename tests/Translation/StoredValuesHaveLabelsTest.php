<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Values that are really stored (seed data, templates, imports) must have a label in both languages;
 * a raw key like "soa.category.organizational" on a page is a defect (#1661).
 */
final class StoredValuesHaveLabelsTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function keys(): iterable
    {
        foreach (['identification', 'contact', 'financial', 'health', 'behavioral', 'online_identifiers', 'personal_identification'] as $v) {
            yield 'breach category ' . $v => ['data_breach.data_categories.' . $v, 'privacy'];
        }
        foreach (['organizational', 'people', 'physical', 'technological', 'Organizational', 'People'] as $v) {
            yield 'soa category ' . $v => ['soa.category.' . $v, 'soa'];
        }
        yield 'rule dpo consultation' => ['business_rule.dpo_consultation_required', 'workflows'];
        foreach (['unknown_user', 'inactive', 'role_too_low', 'cross_tenant_forbidden'] as $v) {
            yield 'recipient ' . $v => ['form.recipient.' . $v, 'scheduled_reports'];
        }
    }

    #[Test]
    #[DataProvider('keys')]
    public function labelExistsInBothLanguages(string $key, string $domain): void
    {
        self::bootKernel();
        $translator = static::getContainer()->get(TranslatorInterface::class);
        foreach (['de', 'en'] as $locale) {
            self::assertNotSame($key, $translator->trans($key, ['{email}' => 'a@b.c'], $domain, $locale), sprintf('"%s" has no %s label in domain %s', $key, $locale, $domain));
        }
    }
}
