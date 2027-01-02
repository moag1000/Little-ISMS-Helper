<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Permission;
use App\Twig\RoleLabelExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** #1769: words and numbers on German pages that were still shown in English or with a decimal point. */
final class GermanPagesWordsTest extends KernelTestCase
{
    private function twig(): Environment
    {
        self::bootKernel();

        return self::getContainer()->get('twig');
    }

    #[Test]
    public function aComputedPercentageOnAKpiCardUsesTheDecimalComma(): void
    {
        $html = $this->twig()->createTemplate(
            "{% import '_components/_fa_feature_card.html.twig' as c %}{{ c.render({label: 'x', value: 65.4, unit: '%'}) }}{{ c.render({label: 'y', value: 12}) }}{{ c.render({label: 'z', value: 'n/a'}) }}",
        )->render();

        self::assertStringContainsString('65,4', $html);
        self::assertStringNotContainsString('65.4', $html);
        self::assertStringContainsString('>12<', $html);
        self::assertStringContainsString('>n/a<', $html);
    }

    #[Test]
    public function aStepNameOfARegulatoryChainIsShownInGerman(): void
    {
        $html = $this->twig()->createTemplate(
            "{% import '_components/_fa_status_band.html.twig' as b %}{{ b.render({status: 's', workflow: {id: 1, step_name: 'Immediate Response (CISO)'}}) }}",
        )->render();

        self::assertStringContainsString('Sofortmaßnahmen (CISO)', $html);
        self::assertStringNotContainsString('Immediate Response', $html);
    }

    #[Test]
    public function aPermissionReadsAsModuleAndAction(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(RoleLabelExtension::class);
        $permission = (new Permission())->setName('risk.view')->setModule('risks')->setAction('view');

        self::assertSame('Risikomanagement: Ansehen', $extension->permissionLabel($permission));
        self::assertSame('odd.thing', $extension->permissionLabel((new Permission())->setName('odd.thing')->setModule('odd')->setAction('thing')));
    }

    #[Test]
    public function oneOfSeveralReadsInTheSingular(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame('vor 1 Minute', $translator->trans('dashboard.activity.minutes_ago', ['%count%' => 1], 'dashboard', 'de'));
        self::assertSame('vor 5 Minuten', $translator->trans('dashboard.activity.minutes_ago', ['%count%' => 5], 'dashboard', 'de'));
        self::assertStringContainsString('1 von 6 Einträgen ist nicht', $translator->trans('register.crypto.summary.partial', ['%count%' => 1, '%unknown%' => 1, '%total%' => 6, '%classical%' => 0], 'register', 'de'));
        self::assertStringContainsString('2 von 6 Einträgen sind nicht', $translator->trans('register.crypto.summary.partial', ['%count%' => 2, '%unknown%' => 2, '%total%' => 6, '%classical%' => 0], 'register', 'de'));
    }

    #[Test]
    public function thePillAndTheBannerShowTheStepNameInGerman(): void
    {
        $html = $this->twig()->createTemplate(
            "{% import '_components/_fa_workflow_pill.html.twig' as p %}{% import '_components/_lifecycle_pending_banner.html.twig' as b %}"
            . "{{ p.render({id: 1, step_name: 'Immediate Response (CISO)'}) }}{{ b.render({id: 1, workflow_id: 1, title: 'x', status: 'pending', step_name: 'Immediate Response (CISO)'}) }}",
        )->render();

        self::assertStringContainsString('Sofortmaßnahmen (CISO)', $html);
        self::assertStringNotContainsString('Immediate Response', $html);
    }
}
