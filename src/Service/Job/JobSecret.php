<?php

declare(strict_types=1);

namespace App\Service\Job;

use App\Service\Sso\SecretEncryptionInterface;

/**
 * A secret a job needs travels sealed (S37b, T7): job arguments land in
 * `messenger_messages` (Messenger mode) and in the worker's logs, so a password
 * never goes into them in clear text. The sealed value is AEAD-encrypted with the
 * instance key (APP_SECRET), which a copy of the queue table does not contain. The
 * argument name ends in `Sealed` — `JobArgsContainNoSecretsTest` accepts a
 * password/secret/token argument only under that name.
 */
final class JobSecret
{
    public const string ARG_SUFFIX = 'Sealed';

    public function __construct(private readonly SecretEncryptionInterface $encryption)
    {
    }

    public function seal(#[\SensitiveParameter] string $secret): string
    {
        return (string) $this->encryption->encrypt($secret);
    }

    public function open(?string $sealed): string
    {
        return $sealed === null || $sealed === '' ? '' : (string) $this->encryption->decrypt($sealed);
    }
}
