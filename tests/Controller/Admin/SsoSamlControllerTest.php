<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Security\SamlAuthFactory;
use App\Service\Sso\SamlSettingsStore;
use App\Tests\Support\EnsureUser;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * SAML setup in the UI: only a super admin gets in, saving stores the identity
 * provider (the private key stays encrypted), switching on needs the service
 * certificate, and the login then builds its SAML settings from what was saved.
 */
final class SsoSamlControllerTest extends WebTestCase
{
    private const METADATA = '<EntityDescriptor xmlns="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://idp.example.org/meta">'
        . '<IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
        . '<KeyDescriptor use="signing"><KeyInfo xmlns="http://www.w3.org/2000/09/xmldsig#"><X509Data><X509Certificate>MIIBkTCB+wIJAL==</X509Certificate></X509Data></KeyInfo></KeyDescriptor>'
        . '<SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect" Location="https://idp.example.org/sso"/>'
        . '</IDPSSODescriptor></EntityDescriptor>';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->em->getConnection()->executeStatement("DELETE FROM system_settings WHERE category = 'sso_saml'");
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->executeStatement("DELETE FROM system_settings WHERE category = 'sso_saml'");
        parent::tearDown();
    }

    #[Test]
    public function onlyASuperAdminGetsIn(): void
    {
        $this->client->loginUser(EnsureUser::with($this->em, ['ROLE_ADMIN']));
        $this->client->request('GET', '/de/admin/sso/saml');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(EnsureUser::with($this->em, ['ROLE_SUPER_ADMIN']));
        $this->client->request('GET', '/de/admin/sso/saml');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function metadataFillsTheFieldsAndSwitchingOnNeedsTheServiceCertificate(): void
    {
        $this->client->loginUser(EnsureUser::with($this->em, ['ROLE_SUPER_ADMIN']));
        $store = static::getContainer()->get(SamlSettingsStore::class);
        self::assertInstanceOf(SamlSettingsStore::class, $store);

        $crawler = $this->client->request('GET', '/de/admin/sso/saml');
        $form = $crawler->selectButton('Speichern')->form([
            'saml_settings[metadataXml]' => self::METADATA,
            'saml_settings[enabled]' => '1',
        ]);
        $this->client->submit($form);
        self::assertSame(0, $store->isStored() ? 1 : 0, 'without a service certificate nothing is switched on or stored');

        $this->client->request('GET', '/de/admin/sso/saml');
        $token = $this->client->getCrawler()->filter('form[action$="/key-pair"] input[name=_token]')->attr('value');
        $this->client->request('POST', '/de/admin/sso/saml/key-pair', ['_token' => $token]);
        self::assertTrue($store->hasServiceKeyPair());

        $crawler = $this->client->request('GET', '/de/admin/sso/saml');
        $this->client->submit($crawler->selectButton('Speichern')->form([
            'saml_settings[metadataXml]' => self::METADATA,
            'saml_settings[enabled]' => '1',
        ]));

        $saved = $store->load();
        self::assertNotNull($saved);
        self::assertSame('https://idp.example.org/meta', $saved['entityId']);
        self::assertSame('https://idp.example.org/sso', $saved['ssoUrl']);
        self::assertSame('MIIBkTCB+wIJAL==', $saved['idpCert']);
        self::assertTrue($store->isEnabled());

        $rawKey = $this->em->getConnection()->fetchAssociative("SELECT value, encrypted_value FROM system_settings WHERE category = 'sso_saml' AND setting_key = 'sp_private_key'");
        self::assertStringNotContainsString('PRIVATE KEY', implode('', array_map('strval', (array) $rawKey)), 'the private key is stored encrypted');
    }

    #[Test]
    public function theLoginUsesTheSavedSetupAndAnOffSwitchBlocksIt(): void
    {
        $store = static::getContainer()->get(SamlSettingsStore::class);
        self::assertInstanceOf(SamlSettingsStore::class, $store);
        $store->generateServiceKeyPair('isms.example.org', null);
        $store->save(true, ['entityId' => 'https://idp.example.org/meta', 'ssoUrl' => 'https://idp.example.org/sso', 'sloUrl' => '', 'idpCert' => self::cert()], null);
        $factory = static::getContainer()->get(SamlAuthFactory::class);
        self::assertInstanceOf(SamlAuthFactory::class, $factory);

        $settings = $factory->createAuth()->getSettings();
        self::assertSame('https://idp.example.org/sso', $settings->getIdPData()['singleSignOnService']['url']);
        self::assertSame('https://idp.example.org/sso', $settings->getIdPData()['singleLogoutService']['url'], 'empty logout URL falls back to the sign-in URL');

        $store->save(false, ['entityId' => 'https://idp.example.org/meta', 'ssoUrl' => 'https://idp.example.org/sso', 'sloUrl' => '', 'idpCert' => self::cert()], null);
        $this->expectException(\App\Exception\BusinessRule\BusinessRuleException::class);
        $factory->createAuth();
    }

    private static function cert(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'idp.example.org'], $key);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $csr);
        $cert = openssl_csr_sign($csr, null, $key, 30);
        self::assertNotFalse($cert);
        openssl_x509_export($cert, $pem);

        return $pem;
    }
}
