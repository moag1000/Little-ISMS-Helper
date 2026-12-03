<?php

declare(strict_types=1);

namespace App\Form\GateFixture;

use App\Service\ModuleConfigurationService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/** Gate 11 fixture (form pass, G58-G61): hidden spellings of a gate and of a field name. */
final class ModuleMutationsType extends AbstractType
{
    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly object $flags,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('doraUngated', TextType::class); // expect: gate11.formField
        $prefix = $options['prefix'];
        $this->addDynamic($builder, 'x');
        $builder->add($prefix . 'DoraNote', TextType::class); // expect: gate11.formFieldDynamic
        if ($this->moduleConfiguration->isModuleActive('nis2_dora')) {
            $builder->add($prefix . 'Gated', TextType::class);
            $builder->add('doraOk', TextType::class);
            $this->addGdpr($builder);
        }
        // @no-module-gate-required: prefix is always a neutral note field
        $builder->add($prefix . 'Neutral', TextType::class);

        // G61: a local variable folds to a regulatory name
        $f = 'gdpr' . 'Dyn';
        $builder->add($f, TextType::class); // expect: gate11.formField

        // G59: addGdpr() is also called through an array callable outside any gate
        array_map([$this, 'addGdpr'], [$builder]);

        // G59 (first-class callable)
        $call = $this->addDora(...);
        $call($builder);

        // G60: a foreign object named isModuleActive gates nothing
        if ($this->flags->isModuleActive('privacy')) {
            $builder->add('gdprForeign', TextType::class); // expect: gate11.formField
        }
    }

    private function addDynamic(FormBuilderInterface $builder, string $name): void
    {
        $builder->add($name, TextType::class); // expect: gate11.formFieldDynamic
    }

    private function addGdpr(FormBuilderInterface $builder): void
    {
        $builder->add('gdprHelper', TextType::class); // expect: gate11.formField
    }

    private function addDora(FormBuilderInterface $builder): void
    {
        $builder->add('doraHelper', TextType::class); // expect: gate11.formField
    }
}
