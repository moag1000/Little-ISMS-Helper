<?php

declare(strict_types=1);

namespace App\Form\Extension;

use App\Attribute\PersonalDataResource;
use App\Security\Voter\PersonalDataRecordVoter;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * S37a in the web form: editing a STORED record, an account that may not read its personal fields
 * ({@see PersonalDataRecordVoter::VIEW_FIELDS}) gets the form without them — the form must not show what the page
 * hides. The list of fields comes from `#[PersonalDataResource(fields: [...])]`; creating a record leaves the
 * fields in (there is nothing to protect yet). A removed field is not submitted, so the stored value stays.
 */
final class PersonalFieldsFormExtension extends AbstractTypeExtension
{
    public function __construct(private readonly AuthorizationCheckerInterface $authorization)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $dataClass = $options['data_class'] ?? null;
        if (!is_string($dataClass) || ($options['compound'] ?? true) === false || !class_exists($dataClass)) {
            return;
        }
        $attributes = (new \ReflectionClass($dataClass))->getAttributes(PersonalDataResource::class);
        $fields = $attributes === [] ? [] : $attributes[0]->newInstance()->fields;
        if ($fields === []) {
            return;
        }
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($fields): void {
            $form = $event->getForm();
            $record = $event->getData();
            if (!$form->isRoot() || !is_object($record) || !WriteRuleFormExtension::isStored($record)) {
                return;
            }
            if ($this->authorization->isGranted(PersonalDataRecordVoter::VIEW_FIELDS, $record)) {
                return;
            }
            foreach ($fields as $field) {
                if ($form->has($field)) {
                    $form->remove($field);
                }
            }
        });
    }
}
