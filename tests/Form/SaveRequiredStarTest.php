<?php

declare(strict_types=1);

namespace App\Tests\Form;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Validator\Constraints\NotBlank;
use Twig\Environment;
use App\Entity\BusinessContinuityPlan;
use App\Form\BusinessContinuityPlanType;

/** #1701: a field that blocks saving when empty carries the star even though the form says required: false. */
final class SaveRequiredStarTest extends KernelTestCase
{
    private function labels(): string
    {
        self::bootKernel();
        $http = Request::create('/de/x');
        $http->setLocale('de');
        $http->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $form = self::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, null, ['csrf_protection' => false])
            ->add('must', TextType::class, ['required' => false, 'constraints' => [new NotBlank()], 'label' => 'Pflichtfeld', 'translation_domain' => false])
            ->add('may', TextType::class, ['required' => false, 'label' => 'Freiwillig', 'translation_domain' => false])
            ->getForm()->createView();

        return self::getContainer()->get(Environment::class)
            ->createTemplate('{{ form_label(form.must) }}|{{ form_label(form.may) }}')->render(['form' => $form]);
    }

    #[Test]
    public function onlyTheFieldThatRefusesEmptyGetsTheStar(): void
    {
        [$must, $may] = explode('|', $this->labels());

        self::assertStringContainsString(' required', $must);
        self::assertStringNotContainsString(' required', $may);
    }

    /** The rule sits on the entity and the real form never repeats it; `mapped: false` fields get none. */
    #[Test]
    public function aRealFormTakesTheRuleFromItsEntity(): void
    {
        self::bootKernel();
        $http = Request::create('/de/x');
        $http->setLocale('de');
        $http->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $view = self::getContainer()->get(FormFactoryInterface::class)
            ->create(BusinessContinuityPlanType::class, new BusinessContinuityPlan(), ['csrf_protection' => false])->createView();

        self::assertTrue($view['activationCriteria']->vars['save_required'] ?? false, 'NotBlank on the entity gives the star');
        self::assertTrue($view['recoveryProcedures']->vars['save_required'] ?? false);
        self::assertFalse($view['status']->vars['save_required'] ?? false, 'a field the workflow sets is not asked of the person');
    }
}
