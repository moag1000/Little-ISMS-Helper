<?php

declare(strict_types=1);

namespace App\Tests\Form;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

/** #1701: the list at the top of a refused form said what was wrong but never at which field. */
final class FormErrorSummaryNamesTheFieldTest extends KernelTestCase
{
    private function summary(string $message): string
    {
        self::bootKernel();
        $http = Request::create('/de/x');
        $http->setLocale('de');
        $http->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $form = self::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, null, ['csrf_protection' => false, 'translation_domain' => false])
            ->add('reference', TextType::class, ['label' => 'Referenznummer'])
            ->getForm();
        $form->submit(['reference' => 'x']);
        $form->get('reference')->addError(new FormError($message));

        return self::getContainer()->get(Environment::class)
            ->createTemplate("{% include '_components/_form_error_summary.html.twig' with { form: form } only %}")
            ->render(['form' => $form->createView()]);
    }

    #[Test]
    public function theFieldLabelStandsBeforeTheMessage(): void
    {
        self::assertStringContainsString('Referenznummer: Diese Zeichenkette ist zu lang.', $this->summary('Diese Zeichenkette ist zu lang.'));
    }

    #[Test]
    public function aMessageThatNamesItsFieldIsNotPrefixedTwice(): void
    {
        $html = $this->summary('Verantwortlich: Benutzer oder Person aus Stammdaten erforderlich.');

        self::assertStringContainsString('Verantwortlich: Benutzer oder Person', $html);
        self::assertStringNotContainsString('Referenznummer', $html);
    }
}
