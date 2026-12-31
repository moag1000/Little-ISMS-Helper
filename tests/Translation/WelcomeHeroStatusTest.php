<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/** #1769: the start page said "1 dringende Aufgaben"; the counts now take their own singular. */
final class WelcomeHeroStatusTest extends KernelTestCase
{
    #[Test]
    public function oneItemIsSingularAndManyArePlural(): void
    {
        self::bootKernel();
        $t = self::getContainer()->get(TranslatorInterface::class);
        self::assertSame('1 dringende Aufgabe', $t->trans('welcome.action.urgent_tasks', ['%count%' => 1], 'welcome', 'de'));
        self::assertSame('2 dringende Aufgaben', $t->trans('welcome.action.urgent_tasks', ['%count%' => 2], 'welcome', 'de'));
        self::assertSame('1 Risiko erfasst', $t->trans('welcome.hero.risks_recorded', ['%count%' => 1], 'welcome', 'de'));
        self::assertSame('3 Risiken erfasst', $t->trans('welcome.hero.risks_recorded', ['%count%' => 3], 'welcome', 'de'));
        self::assertSame('1 urgent task', $t->trans('welcome.action.urgent_tasks', ['%count%' => 1], 'welcome', 'en'));
        self::assertSame('1 risk recorded', $t->trans('welcome.hero.risks_recorded', ['%count%' => 1], 'welcome', 'en'));
    }
}
