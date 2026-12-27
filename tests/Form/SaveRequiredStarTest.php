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

    /**
     * Rules written as a callback, on the entity (Risk, ProcessingActivity) or on the form itself (the responsible
     * person), reach the star too. The entity is validated empty, so a rule that needs another value stays without.
     *
     * @return iterable<string, array{class-string, class-string, list<string>}>
     */
    public static function callbackRules(): iterable
    {
        yield 'risk: asset and owner' => [\App\Form\RiskType::class, \App\Entity\Risk::class, ['asset', 'riskOwner']];
        yield 'processing: contact and DPO' => [\App\Form\ProcessingActivityType::class, \App\Entity\ProcessingActivity::class, ['contactPersonUser', 'dataProtectionOfficer', 'recipientCategories']];
        yield 'DPIA: DPO, conductor, approver' => [\App\Form\DataProtectionImpactAssessmentType::class, \App\Entity\DataProtectionImpactAssessment::class, ['dataProtectionOfficer', 'conductor', 'approverPerson']];
        yield 'training: trainer' => [\App\Form\TrainingType::class, \App\Entity\Training::class, ['trainerUser']];
        yield 'crisis team: leader and deputy' => [\App\Form\CrisisTeamType::class, \App\Entity\CrisisTeam::class, ['teamLeader', 'deputyLeader']];
    }

    /**
     * @param class-string $type
     * @param class-string $entity
     * @param list<string> $starred
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('callbackRules')]
    public function aCallbackRuleGivesTheStar(string $type, string $entity, array $starred): void
    {
        self::bootKernel();
        $http = Request::create('/de/x');
        $http->setLocale('de');
        $http->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $view = self::getContainer()->get(FormFactoryInterface::class)
            ->create($type, new $entity(), ['csrf_protection' => false])->createView();

        foreach ($starred as $field) {
            self::assertTrue($view[$field]->vars['save_required'] ?? $view[$field]->vars['required'], $field . ' is asked of the person');
        }
    }

    /** The legend explains the star, also when every star comes from the record's rules and none from the widget. */
    #[Test]
    public function theLegendAppearsWhenOnlyTheRecordsRulesGiveStars(): void
    {
        self::bootKernel();
        $http = Request::create('/de/x');
        $http->setLocale('de');
        $http->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($http);
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $twig = self::getContainer()->get(Environment::class);
        $legend = "{% include '_components/_form_required_legend.html.twig' with { form: form } only %}";

        $with = $factory->createBuilder(FormType::class, null, ['csrf_protection' => false])
            ->add('must', TextType::class, ['required' => false, 'constraints' => [new NotBlank()]])->getForm()->createView();
        $without = $factory->createBuilder(FormType::class, null, ['csrf_protection' => false])
            ->add('may', TextType::class, ['required' => false])->getForm()->createView();

        self::assertStringContainsString('*', $twig->createTemplate($legend)->render(['form' => $with]));
        self::assertSame('', trim($twig->createTemplate($legend)->render(['form' => $without])));
    }
}
