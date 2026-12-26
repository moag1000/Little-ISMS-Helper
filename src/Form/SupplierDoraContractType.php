<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BusinessProcess;
use App\Entity\SupplierDoraContract;
use App\Repository\BusinessProcessRepository;
use App\Service\Authority\DoraRoiCodeLists;
use App\Service\TenantContext;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One contract of a provider in the DORA register of information (rows of the supplier form's contract list).
 * Codes come from the EBA lists (English labels); built only for organisations with a DORA category.
 */
class SupplierDoraContractType extends AbstractType implements SectionMapInterface
{
    public function __construct(
        private readonly DoraRoiCodeLists $doraCodeLists,
        private readonly TenantContext $tenantContext,
    ) {
    }

    public static function getSectionMap(): array
    {
        return [
            'contract' => ['reference', 'arrangementType', 'serviceType', 'startDate', 'endDate', 'annualCost', 'terminationReason', 'noticeDaysEntity', 'noticeDaysProvider', 'supportedFunctions'],
            'locations' => ['governingLawCountry', 'serviceCountry', 'dataStored', 'dataStorageCountry', 'dataManagementCountry', 'dataSensitivity', 'reliance'],
            'assessment' => ['substitutability', 'substitutabilityReason', 'reintegration', 'alternativesIdentified', 'alternatives'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $list = fn (string $column): array => array_flip($this->doraCodeLists->allowedValues('B_02.02', $column));
        $country = static fn (string $key): array => [
            'label' => 'supplier.field.' . $key,
            'required' => false,
            'placeholder' => 'supplier.placeholder.dora_not_stated',
            'attr' => ['data-controller' => 'tom-select'],
        ];
        $builder
            ->add('startDate', DateType::class, ['input' => 'datetime_immutable', 'widget' => 'single_text', 'label' => 'supplier.field.dora_contract_start', 'required' => false])
            ->add('endDate', DateType::class, ['input' => 'datetime_immutable', 'widget' => 'single_text', 'label' => 'supplier.field.dora_contract_end', 'help' => 'supplier.help.dora_contract_end', 'required' => false])
            ->add('reference', TextType::class, ['label' => 'supplier.field.dora_contract_reference', 'help' => 'supplier.help.dora_contract_reference', 'required' => false, 'attr' => ['maxlength' => 50]])
            ->add('arrangementType', ChoiceType::class, ['label' => 'supplier.field.dora_arrangement_type', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_02.01', 'c0020')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('serviceType', ChoiceType::class, ['label' => 'supplier.field.dora_service_type', 'choices' => $list('c0060'), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false, 'attr' => ['data-controller' => 'tom-select']])
            ->add('annualCost', NumberType::class, ['label' => 'supplier.field.dora_annual_cost', 'help' => 'supplier.help.dora_annual_cost', 'required' => false, 'scale' => 2, 'html5' => true])
            ->add('terminationReason', ChoiceType::class, ['label' => 'supplier.field.dora_termination_reason', 'help' => 'supplier.help.dora_termination_reason', 'choices' => $list('c0090'), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('noticeDaysEntity', IntegerType::class, ['label' => 'supplier.field.dora_notice_days_entity', 'required' => false, 'attr' => ['min' => 0]])
            ->add('noticeDaysProvider', IntegerType::class, ['label' => 'supplier.field.dora_notice_days_provider', 'required' => false, 'attr' => ['min' => 0]])
            ->add('governingLawCountry', CountryType::class, $country('dora_governing_law_country'))
            ->add('serviceCountry', CountryType::class, $country('dora_service_country'))
            ->add('dataStored', ChoiceType::class, ['label' => 'supplier.field.dora_data_stored', 'choices' => ['supplier.choice.yes' => true, 'supplier.choice.no' => false], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('dataStorageCountry', CountryType::class, $country('dora_data_storage_country'))
            ->add('dataManagementCountry', CountryType::class, $country('dora_data_management_country'))
            ->add('dataSensitivity', ChoiceType::class, ['label' => 'supplier.field.dora_data_sensitivity', 'choices' => ['supplier.dora_level.low' => 'low', 'supplier.dora_level.medium' => 'medium', 'supplier.dora_level.high' => 'high'], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('reliance', ChoiceType::class, ['label' => 'supplier.field.dora_reliance', 'choices' => ['supplier.dora_reliance.not_significant' => 'not_significant', 'supplier.dora_reliance.low' => 'low', 'supplier.dora_reliance.material' => 'material', 'supplier.dora_reliance.full' => 'full'], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('substitutability', ChoiceType::class, ['label' => 'supplier.field.dora_substitutability', 'help' => 'supplier.help.dora_substitutability', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0050')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('substitutabilityReason', ChoiceType::class, ['label' => 'supplier.field.dora_substitutability_reason', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0060')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('reintegration', ChoiceType::class, ['label' => 'supplier.field.dora_reintegration', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0090')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            ->add('alternativesIdentified', ChoiceType::class, ['label' => 'supplier.field.dora_alternatives_identified', 'choices' => ['supplier.choice.yes' => true, 'supplier.choice.no' => false], 'placeholder' => 'supplier.placeholder.dora_not_assessed', 'required' => false])
            ->add('alternatives', TextType::class, ['label' => 'supplier.field.dora_alternatives', 'required' => false, 'attr' => ['maxlength' => 255]])
            ->add('supportedFunctions', EntityType::class, [
                'class' => BusinessProcess::class,
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
                'label' => 'supplier.field.dora_supported_functions',
                'help' => 'supplier.help.dora_supported_functions',
                'attr' => ['data-controller' => 'tom-select'],
                'query_builder' => static fn (BusinessProcessRepository $r) => $r->createQueryBuilder('p')
                    ->where('p.tenant = :tenant')->andWhere('p.doraFunction = true')
                    ->setParameter('tenant', $tenant)->orderBy('p.name', \SortDirection::Ascending),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SupplierDoraContract::class,
            'translation_domain' => 'suppliers',
        ]);
    }
}
