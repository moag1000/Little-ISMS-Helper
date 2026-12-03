<?php

declare(strict_types=1);

namespace App\Tests\Service\Job;

use App\Service\Job\JobSecret;
use App\Service\Sso\SecretEncryptionInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JobSecretTest extends TestCase
{
    #[Test]
    public function aSealedSecretIsNotTheSecretAndOpensAgain(): void
    {
        $encryption = new class () implements SecretEncryptionInterface {
            public function encrypt(?string $plaintext): ?string
            {
                return $plaintext === null ? null : 'v1:' . strrev($plaintext);
            }

            public function decrypt(?string $envelope): ?string
            {
                return $envelope === null ? null : strrev(substr($envelope, 3));
            }
        };
        $secret = new JobSecret($encryption);

        $sealed = $secret->seal('Correct-Horse-9!');

        self::assertStringNotContainsString('Correct-Horse', $sealed);
        self::assertSame('Correct-Horse-9!', $secret->open($sealed));
        self::assertSame('', $secret->open(''));
        self::assertSame('', $secret->open(null));
    }
}
