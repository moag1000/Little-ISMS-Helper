<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint\Rule\Global;

use App\AlvaHint\Rule\Global\SsoOhneOeffentlicheAdresseRule;
use App\Entity\IdentityProvider;
use App\Entity\Tenant;
use App\Entity\User;
use App\Http\PublicUrlGenerator;
use App\Repository\IdentityProviderRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** #1210: SSO enabled while DEFAULT_URI is still the placeholder. */
final class SsoOhneOeffentlicheAdresseRuleTest extends TestCase
{
    /** @param list<IdentityProvider> $providers */
    private function rule(?string $defaultUri, array $providers): SsoOhneOeffentlicheAdresseRule
    {
        $repo = $this->createStub(IdentityProviderRepository::class);
        $repo->method('findEnabledForTenant')->willReturn($providers);

        return new SsoOhneOeffentlicheAdresseRule(
            new PublicUrlGenerator($this->createStub(UrlGeneratorInterface::class), $defaultUri),
            $repo,
        );
    }

    #[Test]
    public function hintsWhenSsoIsEnabledAndAddressIsPlaceholder(): void
    {
        $hint = $this->rule('http://localhost', [new IdentityProvider()])->evaluate(new Tenant(), new User());

        self::assertNotNull($hint);
        self::assertSame('global.sso_ohne_oeffentliche_adresse', $hint->key);
        self::assertSame('monitoring_health', $hint->actionRoute);
    }

    #[Test]
    public function silentWithPublicAddress(): void
    {
        self::assertNull($this->rule('https://isms.example.com', [new IdentityProvider()])->evaluate(new Tenant(), new User()));
    }

    #[Test]
    public function silentWithoutEnabledProvider(): void
    {
        self::assertNull($this->rule('http://localhost', [])->evaluate(new Tenant(), new User()));
    }
}
