<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Twig\CryptoAssessmentExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/** #1778: the words the new crypto statements need exist in both languages, and the wizard list reads the inventory's family. */
final class CryptoPagesWordsTest extends KernelTestCase
{
    #[Test]
    public function theWizardListAsksTheInventoryWhichMethodsAreClassical(): void
    {
        self::bootKernel();
        $ext = self::getContainer()->get(CryptoAssessmentExtension::class);

        self::assertSame('classical', $ext->familyOf('RSA-3072'));
        self::assertSame('classical', $ext->familyOf('ECDH-P256'));
        self::assertSame('unaffected', $ext->familyOf('AES-256-GCM'));
    }

    #[Test]
    public function theNewStatementsHaveWordsInBothLanguages(): void
    {
        self::bootKernel();
        $t = self::getContainer()->get(TranslatorInterface::class);
        foreach ([
            ['register.crypto.deadline_now', 'register'],
            ['register.crypto.note.hybrid_open', 'register'],
            ['policy_wizard.step.operational_baselines.crypto_classical_note', 'policy_wizard'],
        ] as [$key, $domain]) {
            foreach (['de', 'en'] as $locale) {
                self::assertNotSame($key, $t->trans($key, [], $domain, $locale), $key . ' ' . $locale);
            }
        }
    }
}
