<?php

declare(strict_types=1);

namespace App\Security\StepUp;

use App\Entity\MfaToken;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\MfaService;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one check behind every change of a person's own credentials (S45): a new password, a removed
 * or re-issued second factor, new backup codes. A logged-in session alone is not enough — a stolen
 * session cookie must not take over the account — so the person proves the CURRENT password or a
 * code of an active second factor (TOTP or backup code) in the same request.
 *
 * Accounts that sign in only through SSO have no local password; they prove with their second factor,
 * and without one the change is refused ({@see StepUpOutcome::Unavailable}): a session alone must not
 * create a local credential.
 *
 * Attempts are throttled per person (shared `reauth` budget), failures are audit-logged without
 * the submitted values. Any controller action that writes a password or a MfaToken of the signed-in
 * person calls this; `tests/Security/CredentialStepUpContractTest` finds every such action itself.
 */
final class CredentialStepUp
{
    public const PASSWORD_FIELD = 'current_password';
    public const CODE_FIELD = 'mfa_code';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly MfaService $mfaService,
        private readonly AuditLogger $auditLogger,
        private readonly RateLimiterFactory $reauthLimiter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** The token is a second factor of the signed-in person themselves (the admin pages never reset one's own). */
    public function isOwnFactor(?object $actor, MfaToken $token): bool
    {
        return $actor instanceof User && $actor->getId() !== null && $token->getUser()?->getId() === $actor->getId();
    }

    /** The person can prove with their local password. */
    public function acceptsPassword(User $user): bool
    {
        return $user->getPassword() !== null && $user->getPassword() !== '';
    }

    /** The person can prove with a code of an active second factor. */
    public function acceptsCode(User $user): bool
    {
        return $this->mfaService->userHasMfaEnabled($user);
    }

    /**
     * Audit entry for a new password (who changed it: the person or an administrator). A password typed by an
     * administrator is a temporary one: the account must change it on the first sign-in (#1759).
     */
    public function auditPasswordChange(User $user, bool $bySelf): void
    {
        if (!$bySelf) {
            $user->requirePasswordChange();
        }
        $this->auditLogger->logCustom(
            'password_changed',
            'User',
            $user->getId(),
            null,
            ['by' => $bySelf ? 'self' : 'admin'],
            sprintf('Password of user "%s" changed', $user->getEmail())
        );
    }

    public function verifyRequest(User $user, Request $request): StepUpOutcome
    {
        return $this->verify(
            $user,
            self::scalar($request->request->all()[self::PASSWORD_FIELD] ?? null),
            self::scalar($request->request->all()[self::CODE_FIELD] ?? null),
        );
    }

    /**
     * For a user form with the fields `plainPassword`, `currentPassword` and `mfaCode`: a submitted new
     * password without proof of the current credential makes the form invalid (error on `currentPassword`).
     */
    public function guardPasswordChangeForm(FormInterface $form, User $user): void
    {
        if (!$form->isSubmitted() || !$form->has('plainPassword') || !$form->has('currentPassword')) {
            return;
        }
        $new = $form->get('plainPassword')->getData();
        if (!is_string($new) || trim($new) === '') {
            return;
        }
        $outcome = $this->verify(
            $user,
            self::scalar($form->get('currentPassword')->getData()),
            self::scalar($form->has('mfaCode') ? $form->get('mfaCode')->getData() : null),
        );
        if ($outcome !== StepUpOutcome::Ok) {
            $form->get('currentPassword')->addError(new FormError($this->translator->trans($outcome->flashKey(), [], 'mfa')));

            return;
        }
        // The new password must differ from the one in use (#1759: the temporary one is known to somebody else).
        if ($this->acceptsPassword($user) && $this->passwordHasher->isPasswordValid($user, $new)) {
            $form->get('plainPassword')->addError(new FormError($this->translator->trans('user.validation.password_unchanged', [], 'user')));
        }
    }

    public function verify(User $user, ?string $password, ?string $code): StepUpOutcome
    {
        $acceptsPassword = $this->acceptsPassword($user);
        $acceptsCode = $this->acceptsCode($user);
        if (!$acceptsPassword && !$acceptsCode) {
            return $this->fail($user, StepUpOutcome::Unavailable);
        }

        $password = $password === null || $password === '' ? null : $password;
        $code = $code === null || trim($code) === '' ? null : trim($code);
        if ($password === null && $code === null) {
            return StepUpOutcome::Missing;
        }

        if (!$this->reauthLimiter->create('stepup-' . ($user->getId() ?? 0))->consume(1)->isAccepted()) {
            return $this->fail($user, StepUpOutcome::Throttled);
        }

        if ($password !== null && $acceptsPassword && $this->passwordHasher->isPasswordValid($user, $password)) {
            return StepUpOutcome::Ok;
        }
        if ($code !== null && $acceptsCode && $this->codeIsValid($user, $code)) {
            return StepUpOutcome::Ok;
        }

        return $this->fail($user, StepUpOutcome::Invalid);
    }

    private function codeIsValid(User $user, string $code): bool
    {
        try {
            foreach ($this->mfaService->getUserMfaTokens($user) as $token) {
                if ($token->getTokenType() === 'totp' && $this->mfaService->verifyTotp($token, $code)) {
                    return true;
                }
                if ($this->mfaService->verifyBackupCode($token, $code)) {
                    return true;
                }
            }
        } catch (TooManyRequestsHttpException) {
            return false;
        }

        return false;
    }

    private function fail(User $user, StepUpOutcome $outcome): StepUpOutcome
    {
        $this->auditLogger->logCustom('credential_step_up_failed', 'User', $user->getId(), [], ['reason' => $outcome->value]);

        return $outcome;
    }

    private static function scalar(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
