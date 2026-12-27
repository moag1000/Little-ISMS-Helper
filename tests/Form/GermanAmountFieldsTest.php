<?php

declare(strict_types=1);

namespace App\Tests\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormFactoryInterface;

/** #1700: every amount field reads a German amount the same way, not only the ones that set `grouping`. */
final class GermanAmountFieldsTest extends KernelTestCase
{
    /** @return iterable<string, array{string, class-string, ?float}> */
    public static function amounts(): iterable
    {
        foreach ([NumberType::class, MoneyType::class] as $type) {
            $n = (new \ReflectionClass($type))->getShortName();
            yield "$n thousands and decimals" => ['60.000.000,00', $type, 60000000.0];
            yield "$n thousands only" => ['45.000.000', $type, 45000000.0];
            yield "$n decimal point" => ['20.5', $type, 20.5];
            yield "$n decimal comma" => ['20,5', $type, 20.5];
            yield "$n negative" => ['-1.234,5', $type, -1234.5];
            yield "$n letters" => ['abc', $type, null];
        }
    }

    /** @param class-string $type */
    #[Test]
    #[DataProvider('amounts')]
    public function readsAGermanAmount(string $typed, string $type, ?float $expected): void
    {
        self::bootKernel();
        \Locale::setDefault('de');
        $form = self::getContainer()->get(FormFactoryInterface::class)->createBuilder()
            ->add('amount', $type, ['scale' => 2, 'required' => false])->getForm();
        $form->submit(['amount' => $typed]);

        if ($expected === null) {
            self::assertFalse($form->get('amount')->isSynchronized(), 'invalid input accepted');

            return;
        }
        self::assertTrue($form->get('amount')->isSynchronized(), $typed . ' refused');
        self::assertEqualsWithDelta($expected, $form->get('amount')->getData(), 0.001);
    }
}
