<?php

declare(strict_types=1);

namespace App\Form\Extension;

use App\Util\LocalizedNumber;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * One reading of typed numbers for every amount field in the German interface (#1700): "60.000.000,00", "1.234,5",
 * "500.000" and "20.5" all mean what the person meant. Symfony's own transformer refuses a thousands dot unless
 * `grouping` is set per field, and then reads "20.5" as 205. The text is normalised by {@see LocalizedNumber} to the
 * plain German form ("1234,5") before the field's own transformer reads it; what does not fit stays as typed, so the
 * field's usual "not a valid number" error still applies. Fields in the browser's number input (`html5`) send a dot
 * by themselves and are left alone, as are other languages.
 */
final class GermanAmountFormExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [NumberType::class, MoneyType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!str_starts_with(\Locale::getDefault(), 'de') || ($options['html5'] ?? false) === true) {
            return;
        }

        // Added after the type's own transformer: on the way in, it runs first.
        $builder->addViewTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => $value,
            static function (mixed $submitted): mixed {
                if (!is_string($submitted)) {
                    return $submitted;
                }
                $text = trim($submitted);
                $negative = str_starts_with($text, '-');
                $number = LocalizedNumber::parse($negative ? substr($text, 1) : $text);

                return $number === null ? $submitted : ($negative ? '-' : '') . LocalizedNumber::format($number);
            },
        ));
    }
}
