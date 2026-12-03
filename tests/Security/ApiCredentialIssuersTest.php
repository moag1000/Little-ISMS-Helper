<?php

declare(strict_types=1);

namespace App\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * S41: whatever issues an API credential is revoked together by the one listener
 * (`RevokeApiTokensOnDeactivationListener`: deactivation, role change; password / second-factor change for
 * OAuth grants), because every issuer writes an `ApiToken` row of the person. A new place that makes
 * `ApiToken` rows (or a new credential entity) has to be added here on purpose — with the decision when its
 * credential ends — instead of appearing beside the listener unnoticed.
 */
final class ApiCredentialIssuersTest extends TestCase
{
    private const array ISSUERS = [
        'Service/ApiTokenManager.php' => 'hand-made token, capped at 365 days, revoked on deactivation and role change',
        'Service/OAuth/OAuthServer.php' => 'OAuth grant, absolute age, also revoked on password and second-factor change',
    ];

    #[Test]
    public function onlyKnownPlacesMakeApiTokens(): void
    {
        $found = [];
        foreach ((new Finder())->files()->in(dirname(__DIR__, 2) . '/src')->name('*.php') as $file) {
            if (preg_match('/new\s+(\\\\App\\\\Entity\\\\)?ApiToken\s*\(/', $file->getContents()) === 1) {
                $found[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }
        sort($found);
        $known = array_keys(self::ISSUERS);
        sort($known);

        self::assertSame($known, $found, 'a new issuer of ApiToken rows needs its revocation decided here (listener, lifetime)');
    }

    #[Test]
    public function theListenerCoversPasswordAndSecondFactorForOauthGrants(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/src/EventListener/RevokeApiTokensOnDeactivationListener.php');
        self::assertStringContainsString("'password'", $code);
        self::assertStringContainsString('MfaToken', $code);
    }
}
