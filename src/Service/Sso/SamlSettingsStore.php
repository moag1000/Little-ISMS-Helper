<?php

declare(strict_types=1);

namespace App\Service\Sso;

use App\Exception\BusinessRule\BusinessRuleException;
use App\Repository\SystemSettingsRepository;
use OneLogin\Saml2\IdPMetadataParser;

/**
 * The one place that reads and writes the installation's SAML login setup
 * (identity provider data and the service provider's own key pair).
 *
 * Until an administrator saves the setup on the admin page, nothing is stored
 * and {@see SamlAuthFactory} keeps using the SAML_* environment variables, so
 * an installation that logs in with them keeps doing so. Once saved, the stored
 * setup wins (and "off" there turns SAML off, whatever the environment says).
 * The private key is encrypted at rest and never leaves this class.
 */
final class SamlSettingsStore
{
    private const CATEGORY = 'sso_saml';

    public function __construct(private readonly SystemSettingsRepository $settings)
    {
    }

    public function isStored(): bool
    {
        return $this->settings->getSetting(self::CATEGORY, 'enabled') !== null;
    }

    public function isEnabled(): bool
    {
        return $this->settings->getSetting(self::CATEGORY, 'enabled') === true;
    }

    /**
     * Stored setup, or null while nothing was saved (environment applies).
     *
     * @return array{entityId: string, ssoUrl: string, sloUrl: string, idpCert: string, spCert: string, spKey: string}|null
     */
    public function load(): ?array
    {
        if (!$this->isStored()) {
            return null;
        }

        return [
            'entityId' => $this->str('idp_entity_id'),
            'ssoUrl' => $this->str('idp_sso_url'),
            'sloUrl' => $this->str('idp_slo_url'),
            'idpCert' => $this->str('idp_cert'),
            'spCert' => $this->str('sp_cert'),
            'spKey' => $this->str('sp_private_key'),
        ];
    }

    public function hasServiceKeyPair(): bool
    {
        return $this->str('sp_cert') !== '' && $this->str('sp_private_key') !== '';
    }

    /**
     * @param array{entityId: string, ssoUrl: string, sloUrl: string, idpCert: string} $idp
     */
    public function save(bool $enabled, array $idp, ?string $by): void
    {
        $this->settings->setSetting(self::CATEGORY, 'idp_entity_id', trim($idp['entityId']), updatedBy: $by);
        $this->settings->setSetting(self::CATEGORY, 'idp_sso_url', trim($idp['ssoUrl']), updatedBy: $by);
        $this->settings->setSetting(self::CATEGORY, 'idp_slo_url', trim($idp['sloUrl']), updatedBy: $by);
        $this->settings->setSetting(self::CATEGORY, 'idp_cert', self::normaliseCertificate($idp['idpCert']), updatedBy: $by);
        $this->settings->setSetting(self::CATEGORY, 'enabled', $enabled, updatedBy: $by);
    }

    /** New self-signed key pair for this installation (the IdP learns the certificate from the metadata). */
    public function generateServiceKeyPair(string $commonName, ?string $by): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false) {
            throw new BusinessRuleException('Key pair could not be generated.', 'saml_key_pair');
        }
        $csr = openssl_csr_new(['commonName' => $commonName], $key, ['digest_alg' => 'sha256']);
        $cert = !$csr instanceof \OpenSSLCertificateSigningRequest ? false : openssl_csr_sign($csr, null, $key, 3650, ['digest_alg' => 'sha256']);
        if ($cert === false || !openssl_x509_export($cert, $certPem) || !openssl_pkey_export($key, $keyPem)) {
            throw new BusinessRuleException('Certificate could not be generated.', 'saml_key_pair');
        }
        $this->settings->setSetting(self::CATEGORY, 'sp_cert', $certPem, updatedBy: $by);
        $this->settings->setSetting(self::CATEGORY, 'sp_private_key', $keyPem, isEncrypted: true, updatedBy: $by);
    }

    /**
     * Reads IdP metadata (XML) into the four fields the form holds.
     *
     * @return array{entityId: string, ssoUrl: string, sloUrl: string, idpCert: string}
     */
    public static function parseIdpMetadata(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $idp = IdPMetadataParser::parseXML($xml)['idp'] ?? [];
        } catch (\Throwable) {
            $idp = [];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $cert = (string) ($idp['x509cert'] ?? ($idp['x509certMulti']['signing'][0] ?? ''));
        if (!is_array($idp) || ($idp['entityId'] ?? '') === '' || $cert === '') {
            throw new BusinessRuleException('No IdP metadata found.', 'saml_metadata');
        }

        return [
            'entityId' => (string) $idp['entityId'],
            'ssoUrl' => (string) ($idp['singleSignOnService']['url'] ?? ''),
            'sloUrl' => (string) ($idp['singleLogoutService']['url'] ?? ''),
            'idpCert' => $cert,
        ];
    }

    /** Certificate body without the PEM frame and line breaks — the form OneLogin takes. */
    public static function normaliseCertificate(string $pem): string
    {
        return trim((string) preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem));
    }

    private function str(string $key): string
    {
        return (string) $this->settings->getSetting(self::CATEGORY, $key, '');
    }
}
