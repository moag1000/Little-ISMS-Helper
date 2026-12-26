<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use App\Entity\MfaToken;
use App\Entity\User;
use App\Repository\MfaTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use OTPHP\TOTP;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * MFA Service for NIS2 Compliance (Art. 21.2.b)
 * Handles TOTP, Backup Codes, and Token Management
 */
final class MfaService
{
    private const int BACKUP_CODES_COUNT = 10;
    private const int BACKUP_CODE_LENGTH = 8; // 5 minutes

    /**
     * @param array<string, int> $passwordHashOptions Argon2 cost options passed to
     *     {@see password_hash()}. Defaults to PHP's compile-time Argon2 defaults
     *     (production-safe). Override in the test environment via
     *     `config/packages/test/services.yaml` to skip the ~125 ms-per-hash cost
     *     for backup-code hashing in {@see self::hashBackupCodes()}.
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MfaTokenRepository $mfaTokenRepository,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        private readonly MfaEncryptionService $mfaEncryptionService,
        private readonly RateLimiterFactory $mfaVerifyLimiter,
        private readonly string $appName = 'Little ISMS Helper',
        private readonly array $passwordHashOptions = [],
    ) {
    }

    /**
     * Generate a new TOTP secret for a user
     */
    public function generateTotpSecret(User $user, string $deviceName = 'Authenticator App'): MfaToken
    {
        // The setup page is a GET: every reload used to leave one more pending
        // token + backup-code set behind. Only the newest enrolment is kept.
        $this->discardPendingTotp($user);

        // Create TOTP instance with a fresh base32-encoded secret (otphp handles encoding)
        $totp = TOTP::generate();
        $totp->setLabel(\App\Util\Param::nonEmpty($user->getEmail(), 'email'));
        $totp->setIssuer(\App\Util\Param::nonEmpty($this->appName, 'appName'));

        // Create MFA token entity
        $mfaToken = new MfaToken();
        $mfaToken->setUser($user);
        $mfaToken->setTokenType('totp');
        $mfaToken->setDeviceName($deviceName);
        $mfaToken->setSecret($this->mfaEncryptionService->encrypt($totp->getSecret()));
        $mfaToken->setIsActive(false); // Will be activated after verification

        // Generate backup codes
        $backupCodes = $this->generateBackupCodes();
        $mfaToken->setBackupCodes($this->hashBackupCodes($backupCodes));

        $this->entityManager->persist($mfaToken);
        $this->entityManager->flush();

        $this->logger->info('TOTP secret generated', [
            'user_id' => $user->getId(),
            'user_email' => $user->getEmail(),
            'device_name' => $deviceName,
        ]);

        // Store unhashed backup codes temporarily for display (will be shown only once)
        $mfaToken->temporaryBackupCodes = $backupCodes;

        return $mfaToken;
    }

    /**
     * Drops unverified, never-used TOTP enrolments of the user.
     */
    public function discardPendingTotp(User $user): void
    {
        foreach ($this->mfaTokenRepository->findBy(['user' => $user, 'tokenType' => 'totp']) as $pending) {
            if (!$pending->isActive() && $pending->getLastUsedAt() === null && $pending->getUsageCount() === 0) {
                $this->entityManager->remove($pending);
            }
        }
    }

    /**
     * Generate QR code for TOTP setup
     */
    public function generateQrCode(MfaToken $mfaToken): string
    {
        if ($mfaToken->getTokenType() !== 'totp') {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException('QR codes can only be generated for TOTP tokens', 'tokenType');
        }

        $user = $mfaToken->getUser();
        $totp = TOTP::createFromSecret(\App\Util\Param::nonEmpty($this->decryptAndMigrate($mfaToken), 'secret'));
        $totp->setLabel(\App\Util\Param::nonEmpty($user->getEmail(), 'email'));
        $totp->setIssuer(\App\Util\Param::nonEmpty($this->appName, 'appName'));

        $provisioningUri = $totp->getProvisioningUri();

        // Generate QR code
        $result = new Builder(
            writer: new PngWriter(),
            writerOptions: [],
            data: $provisioningUri,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        )->build();

        // Return base64 encoded PNG
        return base64_encode($result->getString());
    }

    /**
     * Verify TOTP token and activate MFA if first-time setup
     */
    public function verifyTotp(MfaToken $mfaToken, string $code, bool $isSetup = false): bool
    {
        if ($mfaToken->getTokenType() !== 'totp') {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException('Can only verify TOTP tokens', 'tokenType');
        }

        // Rate limiting check
        $this->checkRateLimit($mfaToken);

        $totp = TOTP::createFromSecret(\App\Util\Param::nonEmpty($this->decryptAndMigrate($mfaToken), 'secret'));

        // Same acceptance window as before (otphp leeway of 1 s), but a code counts once: the time
        // step it belongs to must be later than the last accepted one (NIS-2 Art. 21(2)(j)).
        $step = $this->matchingTotpStep($totp, $code);
        $last = $mfaToken->getLastTotpStep();
        $isValid = $step !== null && ($last === null || $step > $last);
        if ($step !== null && !$isValid) {
            $this->logger->warning('TOTP code reused', ['user_id' => $mfaToken->getUser()->getId()]);
        }

        if ($isValid) {
            $mfaToken->setLastTotpStep($step);
            // Activate token if this is initial setup
            if ($isSetup && !$mfaToken->isActive()) {
                $mfaToken->setIsActive(true);
                $this->logger->info('TOTP token activated', [
                    'user_id' => $mfaToken->getUser()->getId(),
                    'device_name' => $mfaToken->getDeviceName(),
                ]);

                $this->auditLogger->logCustom(
                    'mfa_totp_enabled',
                    'MfaToken',
                    $mfaToken->getId(),
                    null,
                    ['device_name' => $mfaToken->getDeviceName()],
                    sprintf('TOTP MFA enabled for user %s', $mfaToken->getUser()->getEmail())
                );
            }

            // Record successful use
            $mfaToken->recordUsage();
            $this->entityManager->flush();

            return true;
        }

        $this->logger->warning('TOTP verification failed', [
            'user_id' => $mfaToken->getUser()->getId(),
            'device_name' => $mfaToken->getDeviceName(),
        ]);

        return false;
    }

    /**
     * The time step whose code $code is, within the accepted window, or null.
     */
    private function matchingTotpStep(TOTP $totp, string $code): ?int
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $period = max(1, $totp->getPeriod());
        $now = time();
        foreach ([$now, $now - 1, $now + 1] as $timestamp) {
            if (hash_equals($totp->at($timestamp), $code)) {
                return intdiv($timestamp - $totp->getEpoch(), $period);
            }
        }

        return null;
    }

    /**
     * Verify backup code
     */
    public function verifyBackupCode(MfaToken $mfaToken, string $code): bool
    {
        // A TOTP token has already spent one attempt in verifyTotp(); every other
        // token type reaches the backup codes directly and needs its own budget.
        if ($mfaToken->getTokenType() !== 'totp') {
            $this->checkRateLimit($mfaToken);
        }

        $backupCodes = $mfaToken->getBackupCodes();

        if (!$backupCodes || count($backupCodes) === 0) {
            return false;
        }

        // Check if code matches any hashed backup code
        foreach ($backupCodes as $index => $hashedCode) {
            if (password_verify($code, (string) $hashedCode)) {
                // Remove used backup code
                unset($backupCodes[$index]);
                $mfaToken->setBackupCodes(array_values($backupCodes));
                $mfaToken->recordUsage();
                $this->entityManager->flush();

                $this->logger->info('Backup code used', [
                    'user_id' => $mfaToken->getUser()->getId(),
                    'remaining_codes' => count($backupCodes),
                ]);

                $this->auditLogger->logCustom(
                    'mfa_backup_code_used',
                    'MfaToken',
                    $mfaToken->getId(),
                    null,
                    ['remaining_codes' => count($backupCodes)],
                    sprintf('Backup code used for user %s', $mfaToken->getUser()->getEmail())
                );

                // Warn if running low on backup codes
                if (count($backupCodes) <= 2) {
                    $this->logger->warning('Low backup codes', [
                        'user_id' => $mfaToken->getUser()->getId(),
                        'remaining' => count($backupCodes),
                    ]);
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Regenerate backup codes
     */
    public function regenerateBackupCodes(MfaToken $mfaToken): array
    {
        $backupCodes = $this->generateBackupCodes();
        $mfaToken->setBackupCodes($this->hashBackupCodes($backupCodes));
        $this->entityManager->flush();

        $this->logger->info('Backup codes regenerated', [
            'user_id' => $mfaToken->getUser()->getId(),
        ]);

        $this->auditLogger->logCustom(
            'mfa_backup_codes_regenerated',
            'MfaToken',
            $mfaToken->getId(),
            null,
            null,
            sprintf('Backup codes regenerated for user %s', $mfaToken->getUser()->getEmail())
        );

        return $backupCodes;
    }

    /**
     * Get active MFA tokens for user
     */
    public function getUserMfaTokens(User $user): array
    {
        return $this->mfaTokenRepository->findBy(
            ['user' => $user, 'isActive' => true],
            ['enrolledAt' => 'DESC']
        );
    }

    /**
     * Check if user has MFA enabled
     */
    public function userHasMfaEnabled(User $user): bool
    {
        return count($this->getUserMfaTokens($user)) > 0;
    }

    /**
     * Disable MFA token
     */
    public function disableMfaToken(MfaToken $mfaToken): void
    {
        $mfaToken->setIsActive(false);
        $this->entityManager->flush();

        $this->logger->info('MFA token disabled', [
            'user_id' => $mfaToken->getUser()->getId(),
            'token_type' => $mfaToken->getTokenType(),
        ]);

        $this->auditLogger->logCustom(
            'mfa_token_disabled',
            'MfaToken',
            $mfaToken->getId(),
            ['is_active' => true],
            ['is_active' => false],
            sprintf('MFA token disabled for user %s', $mfaToken->getUser()->getEmail())
        );
    }

    /**
     * An administrator removes another person's second factor (lost device). The one writer for
     * that: every admin path calls it, so the audit entry names admin and person (S45, Z-05).
     */
    public function resetByAdmin(MfaToken $mfaToken, ?object $admin): void
    {
        $owner = $mfaToken->getUser();
        $tokenId = $mfaToken->getId();
        $type = $mfaToken->getTokenType();
        $this->entityManager->remove($mfaToken);
        $this->entityManager->flush();

        $this->logger->warning('MFA token reset by administrator', ['user_id' => $owner->getId(), 'token_type' => $type]);
        $this->auditLogger->logCustom(
            'mfa_token_deleted',
            'MfaToken',
            $tokenId,
            ['user_email' => $owner->getEmail(), 'token_type' => $type],
            ['reset_by' => $admin instanceof \Symfony\Component\Security\Core\User\UserInterface ? $admin->getUserIdentifier() : null],
            sprintf('MFA token of user %s reset by administrator', $owner->getEmail())
        );
    }

    /**
     * Get decrypted TOTP secret, auto-encrypting plaintext on first access.
     */
    public function getDecryptedSecret(MfaToken $mfaToken): string
    {
        return $this->decryptAndMigrate($mfaToken);
    }

    /**
     * Decrypt a TOTP secret and auto-encrypt if still plaintext (lazy migration).
     *
     * Eliminates the need to run app:encrypt-mfa-secrets manually after deploy.
     * On first access of a plaintext secret, it is encrypted in-place and flushed.
     */
    private function decryptAndMigrate(MfaToken $mfaToken): string
    {
        $stored = $mfaToken->getSecret();
        if ($stored === null) {
            return '';
        }

        $plaintext = $this->mfaEncryptionService->decrypt($stored);

        // Auto-encrypt plaintext secrets on first read
        if (!$this->mfaEncryptionService->isEncrypted($stored)) {
            $mfaToken->setSecret($this->mfaEncryptionService->encrypt($plaintext));
            $this->entityManager->flush();
            $this->logger->info('Auto-encrypted plaintext TOTP secret', [
                'mfa_token_id' => $mfaToken->getId(),
            ]);
        }

        return $plaintext;
    }

    /**
     * Generate backup codes
     */
    private function generateBackupCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::BACKUP_CODES_COUNT; $i++) {
            $codes[] = $this->generateBackupCode();
        }

        return $codes;
    }

    /**
     * Generate single backup code
     */
    private function generateBackupCode(): string
    {
        $characters = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // Removed ambiguous chars (I, O)
        $code = '';

        for ($i = 0; $i < self::BACKUP_CODE_LENGTH; $i++) {
            $code .= $characters[random_int(0, strlen($characters) - 1)];
        }

        // Format as XXXX-XXXX for readability
        return substr($code, 0, 4) . '-' . substr($code, 4, 4);
    }

    /**
     * Hash backup codes for secure storage
     */
    private function hashBackupCodes(array $codes): array
    {
        $options = $this->passwordHashOptions;

        return array_map(
            fn ($code): string => password_hash((string) $code, PASSWORD_ARGON2ID, $options),
            $codes,
        );
    }

    /**
     * Rate limiting check for verification attempts
     */
    private function checkRateLimit(MfaToken $mfaToken): void
    {
        // Sliding-window limiter (config/packages/rate_limiter.yaml: mfa_verify,
        // 5 attempts / 15 min) — real brute-force protection against guessing
        // TOTP / backup codes, keyed per token.
        $key = 'mfa_verify_' . ($mfaToken->getId() ?? 'unknown');
        $limit = $this->mfaVerifyLimiter->create($key)->consume(1);

        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            throw new TooManyRequestsHttpException(
                $retryAfter,
                'Too many verification attempts. Please wait.',
            );
        }
    }
}
