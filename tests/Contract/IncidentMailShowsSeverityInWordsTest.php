<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Entity\Incident;
use App\Enum\IncidentSeverity;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/** #1661: the mail printed "HIGH" and "IN_PROGRESS" in a German message. */
final class IncidentMailShowsSeverityInWordsTest extends KernelTestCase
{
    #[Test]
    public function theUpdateMailUsesTheWordsOfTheLanguage(): void
    {
        self::bootKernel();
        self::getContainer()->get('translator')->setLocale('de');
        $incident = (new Incident())->setSeverity(IncidentSeverity::High);
        $html = self::getContainer()->get(Environment::class)->render('emails/incident_update.html.twig', [
            'incident' => $incident,
            'changeDescription' => 'x',
        ]);

        self::assertStringContainsString('Hoch', $html);
        self::assertStringNotContainsString('HIGH', $html);
    }
}
