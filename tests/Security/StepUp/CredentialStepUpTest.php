<?php

declare(strict_types=1);

namespace App\Tests\Security\StepUp;

use App\Entity\MfaToken;
use App\Entity\User;
use App\Security\StepUp\CredentialStepUp;
use App\Security\StepUp\StepUpOutcome;
use App\Service\AuditLogger;
use App\Service\MfaService;
use App\Repository\MfaTokenRepository;
use App\Service\MfaEncryptionService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CredentialStepUpTest extends TestCase
{
    /** The second factor of the person is a token with the backup code "BACKUP-1" (or none). */
    private function stepUp(bool $passwordOk, bool $hasFactor, int $limit = 5): CredentialStepUp
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturn($passwordOk);

        $token = new MfaToken();
        $token->setTokenType('hardware');
        $token->setUser(new User());
        $token->setBackupCodes([password_hash('BACKUP-1', PASSWORD_BCRYPT, ['cost' => 4])]);
        $repository = $this->createStub(MfaTokenRepository::class);
        $repository->method('findBy')->willReturn($hasFactor ? [$token] : []);

        $mfaLimiter = new RateLimiterFactory(['id' => 'm', 'policy' => 'sliding_window', 'limit' => 100, 'interval' => '15 minutes'], new InMemoryStorage());
        $mfa = new MfaService(
            $this->createStub(EntityManagerInterface::class),
            $repository,
            $this->createStub(AuditLogger::class),
            $this->createStub(LoggerInterface::class),
            new MfaEncryptionService('test-secret'),
            $mfaLimiter,
        );

        $limiter = new RateLimiterFactory(['id' => 't', 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => '15 minutes'], new InMemoryStorage());

        return new CredentialStepUp($hasher, $mfa, $this->createStub(AuditLogger::class), $limiter, $this->createStub(TranslatorInterface::class));
    }

    private function user(?string $hash): User
    {
        $user = new User();
        $user->setPassword($hash);

        return $user;
    }

    #[Test]
    public function aSessionAloneIsNotEnough(): void
    {
        $s = $this->stepUp(true, true);
        self::assertSame(StepUpOutcome::Missing, $s->verify($this->user('hash'), null, null));
        self::assertSame(StepUpOutcome::Missing, $s->verify($this->user('hash'), '', ' '));
    }

    #[Test]
    public function wrongProofIsRefused(): void
    {
        $s = $this->stepUp(false, true);
        self::assertSame(StepUpOutcome::Invalid, $s->verify($this->user('hash'), 'nope', null));
        self::assertSame(StepUpOutcome::Invalid, $s->verify($this->user('hash'), null, 'WRONG-CODE'));
    }

    #[Test]
    public function currentPasswordOrSecondFactorCodePasses(): void
    {
        self::assertSame(StepUpOutcome::Ok, $this->stepUp(true, false)->verify($this->user('hash'), 'right', null));
        self::assertSame(StepUpOutcome::Ok, $this->stepUp(false, true)->verify($this->user('hash'), null, 'BACKUP-1'));
    }

    #[Test]
    public function ssoOnlyAccountWithoutFactorCannotChange(): void
    {
        $s = $this->stepUp(true, false);
        self::assertSame(StepUpOutcome::Unavailable, $s->verify($this->user(null), 'anything', 'BACKUP-1'));
    }

    #[Test]
    public function ssoOnlyAccountProvesWithItsFactor(): void
    {
        self::assertSame(StepUpOutcome::Ok, $this->stepUp(false, true)->verify($this->user(null), 'ignored', 'BACKUP-1'));
    }

    #[Test]
    public function attemptsAreThrottled(): void
    {
        $s = $this->stepUp(false, false, 2);
        $user = new class () extends User {
            public function getId(): ?int
            {
                return 7;
            }
        };
        $user->setPassword('hash');
        self::assertSame(StepUpOutcome::Invalid, $s->verify($user, 'a', null));
        self::assertSame(StepUpOutcome::Invalid, $s->verify($user, 'b', null));
        self::assertSame(StepUpOutcome::Throttled, $s->verify($user, 'c', null));
    }
}
