<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Parallel editing (one mechanism for every edit form): a form on a stored record
 * that carries a version column (`getLockVersion()`, `#[ORM\Version]`) renders the
 * version it was opened with. When the record has been saved by somebody else in
 * between, the submit becomes a form error "inzwischen geändert" — the typed
 * values stay in the form, nothing is overwritten silently. A POST without the
 * field is not checked (forms of other clients, the REST path has its own 409).
 */
final class OptimisticLockFormExtension extends AbstractTypeExtension
{
    /** Unmapped hidden field with the version the form was opened with. */
    public const string FIELD = '_lock_version';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $dataClass = $options['data_class'] ?? null;
        if (!is_string($dataClass) || !method_exists($dataClass, 'getLockVersion')) {
            return;
        }

        $opened = null;
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use (&$opened): void {
            $form = $event->getForm();
            $record = $event->getData();
            if (!$form->isRoot() || !is_object($record) || !method_exists($record, 'getId')
                || $record->getId() === null || !method_exists($record, 'getLockVersion')) {
                return;
            }
            $opened = (int) $record->getLockVersion();
            $form->add(self::FIELD, HiddenType::class, [
                'mapped' => false,
                'data' => (string) $opened,
                'required' => false,
            ]);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use (&$opened): void {
            $form = $event->getForm();
            if ($opened === null || !$form->isRoot() || !$form->has(self::FIELD)) {
                return;
            }
            $posted = $form->get(self::FIELD)->getData();
            if (!is_string($posted) || $posted === '' || !ctype_digit($posted)) {
                return;
            }
            if ((int) $posted !== $opened) {
                $form->addError(new FormError($this->translator->trans('form.error.stale_version', [], 'validators')));
            }
        });
    }
}
