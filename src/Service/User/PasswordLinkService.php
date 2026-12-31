<?php

declare(strict_types=1);

namespace App\Service\User;

use App\Entity\User;
use App\Http\PublicUrlGenerator;
use App\Repository\UserRepository;
use App\Security\Token\PublicLinkToken;
use App\Service\AuditLogger;
use App\Service\TenantEmailBrandingResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one way a person gets a first or a new password without an administrator knowing it:
 * a single-use link by e-mail (invitation by an administrator, "forgot password" by the
 * person). The database keeps only the hash of the link ({@see PublicLinkToken}); a new link
 * replaces the old one, using it consumes it, and every step is audit-logged without the link.
 *
 * Accounts that sign in through an external provider never get a link: their password is not
 * ours to set. Whether an address belongs to an account is never told to the asker.
 */
final readonly class PasswordLinkService
{
    public const int INVITATION_HOURS = 168;
    public const int RESET_HOURS = 2;
    /** A second request for the same account within this many minutes sends no second mail. */
    public const int RESEND_AFTER_MINUTES = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private MailerInterface $mailer,
        private PublicUrlGenerator $urls,
        private AuditLogger $audit,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private TenantEmailBrandingResolver $branding,
    ) {
    }

    /** True when a link can be sent to this account at all (local password account, active). */
    public function canReceiveLink(User $user): bool
    {
        return \App\Security\UserChecker::refusal($user) === null
            && $user->getEmail() !== null
            && !$user->isAzureUser()
            && $user->getSsoProvider() === null
            && $user->getSsoExternalId() === null;
    }

    /** An administrator invites a person: mail with a link valid for seven days. Returns false when the account cannot get one. */
    public function invite(User $user, string $actor): bool
    {
        if (!$this->canReceiveLink($user)) {
            return false;
        }
        $this->issue($user, self::INVITATION_HOURS, 'invitation', $actor);

        return true;
    }

    /**
     * First access of a new account: a typed password is set; without one an invitation goes out.
     * Returns 'password', 'invited', 'failed' (mail did not go; resend from the user page) or 'none'
     * (external sign-in or inactive account: nothing to send).
     */
    public function provisionAccess(User $user, ?string $plainPassword, string $actor): string
    {
        if ($plainPassword !== null && trim($plainPassword) !== '') {
            $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
            $user->requirePasswordChange(); // typed by an administrator: the person sets their own on the first sign-in (#1759)
            $this->entityManager->flush();

            return 'password';
        }
        if (!$this->canReceiveLink($user)) {
            return 'none';
        }
        try {
            $this->issue($user, self::INVITATION_HOURS, 'invitation', $actor);
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
            return 'failed';
        }

        return 'invited';
    }

    /** A person asked for a reset. Silent for unknown, external and recently served accounts. */
    public function requestReset(string $email): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (!$user instanceof User || !$this->canReceiveLink($user)) {
            return;
        }
        $expires = $user->getPasswordLinkExpiresAt();
        $resetEnd = $this->clock->now()->add(new \DateInterval('PT' . self::RESET_HOURS . 'H'));
        // A reset link issued within the last minutes expires between (now + 2 h - 5 min) and (now + 2 h): no second mail.
        // A longer invitation link does not count; asking for a reset still sends one.
        if ($expires !== null && $user->getPasswordLinkHash() !== null
            && $expires <= $resetEnd && $expires > $resetEnd->sub(new \DateInterval('PT' . self::RESEND_AFTER_MINUTES . 'M'))) {
            return;
        }
        $this->issue($user, self::RESET_HOURS, 'reset', 'self-service');
    }

    /** The account a valid, unexpired link belongs to; null for anything else. */
    public function find(#[\SensitiveParameter] string $token): ?User
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }
        $user = $this->users->findOneBy(['passwordLinkHash' => PublicLinkToken::hash($token)]);
        if (!$user instanceof User) {
            return null;
        }
        $expires = $user->getPasswordLinkExpiresAt();
        if ($expires === null || $expires <= $this->clock->now() || !$this->canReceiveLink($user)) {
            return null;
        }

        return $user;
    }

    /** Sets the password, consumes the link. The caller has checked the password rules. */
    public function redeem(User $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
        $user->setPasswordLink(null, null);
        $user->setIsVerified(true);
        $this->entityManager->flush();
        $this->log('user.password_link_used', $user, 'self-service');
    }

    private function issue(User $user, int $hours, string $kind, string $actor): void
    {
        $token = PublicLinkToken::issue();
        $user->setPasswordLink(PublicLinkToken::hash($token), $this->clock->now()->add(new \DateInterval('PT' . $hours . 'H')));
        $this->entityManager->flush();
        $this->log('user.password_link_issued', $user, $actor, ['kind' => $kind, 'valid_hours' => $hours]);

        $invitation = $kind === 'invitation';
        $url = $this->urls->generate('app_password_set', ['token' => $token]);
        $message = new Email()
            ->from($this->sender($user))
            ->to((string) $user->getEmail())
            ->subject($this->translator->trans($invitation ? 'user.password_link.mail.subject_invitation' : 'user.password_link.mail.subject_reset', [], 'user'))
            ->text($this->translator->trans($invitation ? 'user.password_link.mail.body_invitation' : 'user.password_link.mail.body_reset', [
                '%name%' => (string) $user->getFirstName(),
                '%url%' => $url,
                '%hours%' => $hours,
            ], 'user'));
        $this->mailer->send($message);
    }

    private function sender(User $user): Address
    {
        $branding = $this->branding->resolveFor($user->getTenant());

        return new Address($branding->fromAddress, $branding->fromName);
    }

    /** @param array<string, mixed> $details */
    private function log(string $action, User $user, string $actor, array $details = []): void
    {
        $this->audit->withTenant($user->getTenant(), fn () => $this->audit->logCustom(
            $action,
            'User',
            $user->getId(),
            null,
            $details,
            sprintf('%s: %s', $action, (string) $user->getEmail()),
            $actor,
        ));
    }
}
