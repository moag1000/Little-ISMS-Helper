<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Trait\LocalizedFlashTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Form\SamlSettingsType;
use App\Security\SamlAuthFactory;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\Sso\SamlSettingsStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SAML login setup in the UI (instead of SAML_* environment variables).
 * One setup per installation, so SUPER_ADMIN only (like global OIDC providers).
 * Nothing stored = the environment variables keep applying.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/sso/saml', name: 'admin_sso_saml_')]
#[IsGranted('ROLE_SUPER_ADMIN')]
final class SsoSamlController extends AbstractController
{
    use LocalizedFlashTrait;
    use ModuleGatedControllerTrait;

    public function __construct(
        private readonly SamlSettingsStore $store,
        private readonly SamlAuthFactory $factory,
        private readonly AuditLogger $auditLogger,
        private readonly ModuleConfigurationService $moduleService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'sso';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    #[Route('', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] ?User $user): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $stored = $this->store->load();
        $form = $this->createForm(SamlSettingsType::class, $stored === null ? [] : [
            'entityId' => $stored['entityId'],
            'ssoUrl' => $stored['ssoUrl'],
            'sloUrl' => $stored['sloUrl'],
            'idpCert' => $stored['idpCert'],
            'enabled' => $this->store->isEnabled(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $idp = [
                'entityId' => (string) ($data['entityId'] ?? ''),
                'ssoUrl' => (string) ($data['ssoUrl'] ?? ''),
                'sloUrl' => (string) ($data['sloUrl'] ?? ''),
                'idpCert' => (string) ($data['idpCert'] ?? ''),
            ];
            $ok = true;
            $xml = trim((string) ($data['metadataXml'] ?? ''));
            if ($xml !== '') {
                try {
                    $idp = SamlSettingsStore::parseIdpMetadata($xml);
                } catch (BusinessRuleException) {
                    $form->get('metadataXml')->addError(new \Symfony\Component\Form\FormError($this->translator->trans('sso.saml.error.metadata', [], 'sso')));
                    $ok = false;
                }
            }
            $enabled = (bool) ($data['enabled'] ?? false);
            if ($ok && $enabled) {
                foreach (['entityId' => 'entityId', 'ssoUrl' => 'ssoUrl', 'idpCert' => 'idpCert'] as $field => $key) {
                    if (trim($idp[$key]) === '') {
                        $form->get($field)->addError(new \Symfony\Component\Form\FormError($this->translator->trans('sso.saml.error.required_to_enable', [], 'sso')));
                        $ok = false;
                    }
                }
                if (!$this->store->hasServiceKeyPair()) {
                    $this->addFlash('error', $this->translator->trans('sso.saml.error.no_key_pair', [], 'sso'));
                    $ok = false;
                }
            }
            if ($ok) {
                $this->store->save($enabled, $idp, $user?->getEmail());
                $this->auditLogger->logCustom('sso_saml_saved', 'SystemSettings', null, null, [
                    'enabled' => $enabled,
                    'idp_entity_id' => $idp['entityId'],
                ], 'SAML setup saved in the admin UI');
                $this->addFlash('success', $this->translator->trans('sso.saml.flash.saved', [], 'sso'));

                return $this->redirectToRoute('admin_sso_saml_edit');
            }
        }

        try {
            $urls = $this->factory->serviceProviderUrls();
            $urlError = null;
        } catch (BusinessRuleException $e) {
            $urls = null;
            $urlError = $e->getMessage();
        }

        return $this->render('admin/sso/saml.html.twig', [
            'form' => $form,
            'urls' => $urls,
            'url_error' => $urlError,
            'stored' => $stored !== null,
            'has_key_pair' => $this->store->hasServiceKeyPair(),
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/key-pair', name: 'key_pair', methods: ['POST'])]
    #[IsCsrfTokenValid('sso_saml_key_pair')]
    public function generateKeyPair(#[CurrentUser] ?User $user): Response
    {
        try {
            $host = (string) parse_url($this->factory->baseUrl(), PHP_URL_HOST);
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_sso_saml_edit');
        }
        $this->store->generateServiceKeyPair($host, $user?->getEmail());
        $this->auditLogger->logCustom('sso_saml_key_pair', 'SystemSettings', null, null, null, 'SAML service certificate generated');
        $this->addFlash('success', $this->translator->trans('sso.saml.flash.key_pair', [], 'sso'));

        return $this->redirectToRoute('admin_sso_saml_edit');
    }
}
