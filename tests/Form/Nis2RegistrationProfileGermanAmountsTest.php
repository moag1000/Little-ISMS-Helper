<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\Tenant;
use App\Form\Authority\Nis2RegistrationProfileType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/** #1700: "60.000.000,00" is how a German turnover is written; the form refused it as "not a number". */
final class Nis2RegistrationProfileGermanAmountsTest extends KernelTestCase
{
    #[Test]
    public function turnoverAndBalanceSheetAcceptGermanThousandsSeparators(): void
    {
        self::bootKernel();
        \Locale::setDefault('de');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $tenant = (new Tenant())->setName('N')->setCode('n_' . uniqid());
        $em->persist($tenant);
        $em->flush();
        $form = self::getContainer()->get(FormFactoryInterface::class)->create(
            Nis2RegistrationProfileType::class,
            (new Nis2RegistrationProfile())->setTenant($tenant),
            ['csrf_protection' => false],
        );
        $form->submit(['affectedAnnualTurnoverEur' => '60.000.000,00', 'affectedBalanceSheetEur' => '45.000.000']);

        self::assertCount(0, $form->get('affectedAnnualTurnoverEur')->getErrors(), 'turnover refused');
        self::assertCount(0, $form->get('affectedBalanceSheetEur')->getErrors(), 'balance sheet refused');
        self::assertEquals(60000000.0, $form->get('affectedAnnualTurnoverEur')->getData());
        self::assertEquals(45000000.0, $form->get('affectedBalanceSheetEur')->getData());
    }
}
