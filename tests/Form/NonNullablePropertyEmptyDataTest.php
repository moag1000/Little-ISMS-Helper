<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Form\Extension\NonNullablePropertyEmptyDataExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use PHPUnit\Framework\TestCase;

final class NonNullablePropertyEmptyDataTest extends TestCase
{
    private function factory(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()->addTypeExtension(new NonNullablePropertyEmptyDataExtension(new class () implements \Symfony\Contracts\Translation\TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id;
            } public function getLocale(): string
            {
                return 'de';
            }
        }))->getFormFactory();
    }

    #[Test]
    public function aBlankStringPropertyGetsAnEmptyStringNotNull(): void
    {
        $subject = new NameHolder();
        $form = $this->factory()->createBuilder(TextType::class, null)->getForm();
        $parent = $this->factory()->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, $subject, ['data_class' => NameHolder::class])
            ->add('name', TextType::class)->add('note', TextType::class)->getForm();

        $parent->submit(['name' => '   ', 'note' => '']);

        self::assertSame('', $subject->name, 'string property: null would be a TypeError in the setter');
        self::assertNull($subject->note, 'nullable property keeps null');
        unset($form);
    }

    #[Test]
    public function aMissingDateOnANonNullableDatePropertyBecomesAFormErrorNotAnException(): void
    {
        $subject = new NameHolder();
        $parent = $this->factory()->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, $subject, ['data_class' => NameHolder::class])
            ->add('day', \Symfony\Component\Form\Extension\Core\Type\DateType::class, ['widget' => 'single_text'])->getForm();

        $parent->submit(['day' => '']);

        self::assertCount(1, $parent->get('day')->getErrors());
        self::assertFalse($parent->isValid());
    }

    #[Test]
    public function anEmptyNumberOnAFloatOrIntPropertyBecomesAFormErrorNotAnException(): void
    {
        $subject = new NameHolder();
        $parent = $this->factory()->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, $subject, ['data_class' => NameHolder::class])
            ->add('opacity', \Symfony\Component\Form\Extension\Core\Type\NumberType::class)
            ->add('count', \Symfony\Component\Form\Extension\Core\Type\IntegerType::class)->getForm();

        $parent->submit(['opacity' => '', 'count' => '']);

        self::assertCount(1, $parent->get('opacity')->getErrors());
        self::assertCount(1, $parent->get('count')->getErrors());
        self::assertFalse($parent->isValid());
    }
}

final class NameHolder
{
    public string $name = 'x';
    public ?string $note = 'y';
    public \DateTimeImmutable $day;
    public float $opacity = 0.5;
    public int $count = 1;
}
