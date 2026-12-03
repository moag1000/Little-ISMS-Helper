<?php

declare(strict_types=1);

namespace App\Service\Other;

/** G107: a class without Sso/Saml/Oidc/OAuth in its name that works with the flow types. */
final class ClaimsHelper
{
    public function __construct(private readonly \App\Service\Sso\OidcAuthenticationFlow $flow)
    {
    }

    /**
     * @param array<string, mixed> $idClaims
     * @param array<string, mixed> $userInfo
     * @return array<string, mixed>
     */
    public function merge(array $idClaims, array $userInfo): array
    {
        return array_merge($idClaims, $userInfo); // expect: gate93.claimMerge
    }
}

/** G107: claim arrays of a resource owner. */
final class OwnerClaims
{
    /** @param array<string, mixed> $extra */
    public function merge(\League\OAuth2\Client\Provider\ResourceOwnerInterface $owner, array $extra): array
    {
        return array_merge($owner->toArray(), $extra); // expect: gate93.claimMerge
    }
}

/** No SSO type, no finding: array_merge is fine elsewhere. */
final class UnrelatedHelper
{
    /** @return list<int> */
    public function both(array $a, array $b): array
    {
        return array_merge($a, $b);
    }
}
