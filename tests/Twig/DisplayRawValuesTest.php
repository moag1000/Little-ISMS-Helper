<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Incident;
use App\Enum\IncidentSeverity;
use App\Service\Detail\EntityLinks;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Display fixes of the walkthrough: a derivation sentence counts controls (the record-check row is none),
 * and the link block shows a stored value as a word, never as the raw value.
 */
final class DisplayRawValuesTest extends KernelTestCase
{
    #[Test]
    public function derivationSentenceCountsOnlyTheControls(): void
    {
        $fulfillment = (new ComplianceRequirementFulfillment())->setFulfillmentPercentage(80);
        $fulfillment->setDerivation(80, 'controls_records', [
            ['type' => 'control', 'id' => 1, 'ref' => 'A.1', 'label' => 'One', 'applicable' => true, 'value' => 80],
            ['type' => 'control', 'id' => 2, 'ref' => 'A.2', 'label' => 'Two', 'applicable' => true, 'value' => 80],
            ['type' => 'record', 'ref' => 'R', 'label' => 'compliance.fulfillment_rule.why.excluded', 'domain' => 'compliance', 'route' => null, 'value' => 80],
        ], new \DateTimeImmutable());

        self::bootKernel();
        $html = self::getContainer()->get(Environment::class)->render('compliance/requirement/_fulfillment_card.html.twig', [
            'requirement' => null, 'fulfillment' => $fulfillment, 'is_inherited' => false, 'can_edit' => false,
            'identity_control' => null,
        ]);

        self::assertStringContainsString('Aus 2 Controls', $html);
        self::assertStringNotContainsString('Aus 3 Controls', $html);
    }

    #[Test]
    public function linkItemOfAnIncidentNamesTheTranslationOfItsSeverity(): void
    {
        self::bootKernel();
        $incident = (new Incident())->setTitle('Ausfall')->setSeverity(IncidentSeverity::High);
        (new \ReflectionProperty(Incident::class, 'id'))->setValue($incident, 7);

        $item = (new \ReflectionMethod(EntityLinks::class, 'item'))->invoke(null, $incident);

        self::assertSame(['incident.severity.high', 'incident'], $item['meta_key']);
        $word = self::getContainer()->get(TranslatorInterface::class)->trans($item['meta_key'][0], [], $item['meta_key'][1], 'de');
        self::assertNotSame('incident.severity.high', $word, 'the translation exists');
        self::assertNotSame('high', strtolower($word));
    }
}
