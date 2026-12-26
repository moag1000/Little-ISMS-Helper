<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Supplier;
use App\Entity\Tenant;
use App\Form\SupplierDoraContractType;
use App\Service\TenantContext;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/** A provider can have several contracts; the contract list of the supplier form submits them all. */
final class SupplierDoraContractsFormTest extends KernelTestCase
{
    #[Test]
    public function aSubmittedListBecomesOneContractPerRowOwnedByTheSupplier(): void
    {
        self::bootKernel();
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, 999002);
        static::getContainer()->get(TenantContext::class)->setCurrentTenant($tenant);
        $supplier = (new Supplier())->setName('Cloud Inc')->setServiceProvided('Hosting')->setTenant($tenant);

        $form = static::getContainer()->get(FormFactoryInterface::class)->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, $supplier, ['csrf_protection' => false])
            ->add('doraContracts', \Symfony\Component\Form\Extension\Core\Type\CollectionType::class, ['entry_type' => SupplierDoraContractType::class, 'allow_add' => true, 'allow_delete' => true, 'by_reference' => false])
            ->getForm();
        $form->submit(['doraContracts' => [
            ['reference' => 'C-1', 'serviceType' => 'eba_TA:S19', 'startDate' => '2024-01-01'],
            ['reference' => 'C-2', 'arrangementType' => 'eba_CO:x1'],
        ]]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['C-1', 'C-2'], $supplier->getDoraContracts()->map(static fn ($c): ?string => $c->getReference())->getValues());
        self::assertSame($supplier, $supplier->getDoraContracts()->first()->getSupplier());
        self::assertSame($tenant, $supplier->getDoraContracts()->first()->getTenant(), 'the organisation backup finds the row by its tenant');
        self::assertSame('2024-01-01', $supplier->getDoraContracts()->first()->getStartDate()?->format('Y-m-d'));

        $again = static::getContainer()->get(FormFactoryInterface::class)->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, $supplier, ['csrf_protection' => false])
            ->add('doraContracts', \Symfony\Component\Form\Extension\Core\Type\CollectionType::class, ['entry_type' => SupplierDoraContractType::class, 'allow_add' => true, 'allow_delete' => true, 'by_reference' => false])
            ->getForm();
        $again->submit(['doraContracts' => [1 => ['reference' => 'C-2']]]);
        self::assertSame(['C-2'], $supplier->getDoraContracts()->map(static fn ($c): ?string => $c->getReference())->getValues(), 'a removed row removes the contract');
    }
}
