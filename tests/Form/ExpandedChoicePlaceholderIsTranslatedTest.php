<?php

declare(strict_types=1);

namespace App\Tests\Form;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ExpandedChoicePlaceholderIsTranslatedTest extends KernelTestCase
{
    #[Test]
    public function theEmptyRadioOptionIsGermanInTheGermanInterface(): void
    {
        self::bootKernel();
        $form = self::getContainer()->get(FormFactoryInterface::class)->create(ChoiceType::class, null, [
            'choices' => ['common.yes' => true, 'common.no' => false],
            'expanded' => true,
            'required' => false,
            'csrf_protection' => false,
            'choice_translation_domain' => 'incident',
        ]);
        $view = $form->createView();
        $translator = self::getContainer()->get(TranslatorInterface::class);

        $label = $view->children['placeholder']->vars['label'];
        self::assertInstanceOf(\Symfony\Component\Translation\TranslatableMessage::class, $label);
        self::assertSame('Keine', $label->trans($translator, 'de'));
    }
}
