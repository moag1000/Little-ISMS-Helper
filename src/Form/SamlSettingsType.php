<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Url;

/**
 * SAML identity provider data (Admin > SSO > SAML). Either paste the IdP's
 * metadata (fills the four fields below) or type them in.
 */
final class SamlSettingsType extends AbstractType
{
    public function configureOptions(\Symfony\Component\OptionsResolver\OptionsResolver $resolver): void
    {
        $resolver->setDefault('translation_domain', 'sso');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('metadataXml', TextareaType::class, [
                'label' => 'sso.saml.field.metadata',
                'help' => 'sso.saml.help.metadata',
                'required' => false,
                'attr' => ['rows' => 5],
            ])
            ->add('entityId', TextType::class, ['label' => 'sso.saml.field.entity_id', 'required' => false])
            ->add('ssoUrl', UrlType::class, [
                'label' => 'sso.saml.field.sso_url',
                'required' => false,
                'constraints' => [new Url(protocols: ['https'], requireTld: false)],
            ])
            ->add('sloUrl', UrlType::class, [
                'label' => 'sso.saml.field.slo_url',
                'help' => 'sso.saml.help.slo_url',
                'required' => false,
                'constraints' => [new Url(protocols: ['https'], requireTld: false)],
            ])
            ->add('idpCert', TextareaType::class, [
                'label' => 'sso.saml.field.idp_cert',
                'help' => 'sso.saml.help.idp_cert',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'sso.saml.field.enabled',
                'help' => 'sso.saml.help.enabled',
                'required' => false,
            ]);
    }
}
