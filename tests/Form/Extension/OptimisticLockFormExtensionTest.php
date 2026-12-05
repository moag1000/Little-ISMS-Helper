<?php

declare(strict_types=1);

namespace App\Tests\Form\Extension;

use App\Entity\Risk;
use App\Form\Extension\OptimisticLockFormExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OptimisticLockFormExtensionTest extends TestCase
{
    private function factory(): \Symfony\Component\Form\FormFactoryInterface
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('stale');

        return Forms::createFormFactoryBuilder()
            ->addTypeExtension(new OptimisticLockFormExtension($translator))
            ->getFormFactory();
    }

    private function record(int $id, int $version): Risk
    {
        $risk = new Risk();
        $ref = new \ReflectionProperty(Risk::class, 'id');
        $ref->setValue($risk, $id);
        (new \ReflectionProperty(Risk::class, 'lockVersion'))->setValue($risk, $version);

        return $risk;
    }

    #[Test]
    public function stored_record_renders_version_field(): void
    {
        $form = $this->factory()->create(FormType::class, $this->record(1, 4), ['data_class' => Risk::class]);
        self::assertTrue($form->has(OptimisticLockFormExtension::FIELD));
        self::assertSame('4', $form->get(OptimisticLockFormExtension::FIELD)->getData());
    }

    #[Test]
    public function new_record_has_no_version_field(): void
    {
        $form = $this->factory()->create(FormType::class, new Risk(), ['data_class' => Risk::class]);
        self::assertFalse($form->has(OptimisticLockFormExtension::FIELD));
    }

    #[Test]
    public function stale_version_is_a_form_error_and_matching_one_is_not(): void
    {
        $stale = $this->factory()->create(FormType::class, $this->record(1, 5), ['data_class' => Risk::class]);
        $stale->submit([OptimisticLockFormExtension::FIELD => '4']);
        self::assertFalse($stale->isValid());

        $fresh = $this->factory()->create(FormType::class, $this->record(1, 5), ['data_class' => Risk::class]);
        $fresh->submit([OptimisticLockFormExtension::FIELD => '5']);
        self::assertTrue($fresh->isValid());

        $absent = $this->factory()->create(FormType::class, $this->record(1, 5), ['data_class' => Risk::class]);
        $absent->submit([]);
        self::assertTrue($absent->isValid());
    }
}
