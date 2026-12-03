<?php

declare(strict_types=1);

namespace App\EventSubscriber;

/**
 * Gate 91 fixture: the class carries the name of the real enforcer, the rule pins its ALLOWED_PREFIXES
 * (G100/G101). The real class is autoloaded first, the analysed file contributes only its syntax tree.
 */
final class MfaEnforcerSubscriber
{
    private const ALLOWED_PREFIXES = [
        '/mfa-challenge',
        '/mfa-verify',
        '/logout',
        '/_wdt',
        '/login',
        '/', // expect: gate91.prefixNotAllowed
        '/setup/wizard', // expect: gate91.prefixNotAllowed
        '/setup', // expect: gate91.setupAllowed
        '/set' . 'up/', // expect: gate91.setupAllowed
        '/adm' . 'in', // expect: gate91.prefixNotAllowed
    ];
}
