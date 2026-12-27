<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Security\Voter\UserVoter;
use App\Service\PasswordPolicyResolver;
use App\Service\User\PasswordLinkService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Forgot password and first password by invitation. Public: the one-time link is the proof
 * (see PasswordLinkService). The answer to "forgot" is the same for every address.
 */
final class PasswordLinkController extends AbstractController
{
    public function __construct(
        private readonly PasswordLinkService $links,
        private readonly PasswordPolicyResolver $policy,
        private readonly TranslatorInterface $translator,
        private readonly RateLimiterFactoryInterface $passwordResetLimiter,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    #[IsCsrfTokenValid('password_forgot', methods: ['POST'])]
    #[Route('/password/forgot', name: 'app_password_forgot', methods: ['GET', 'POST'])]
    public function forgot(Request $request): Response
    {
        $sent = false;
        if ($request->isMethod('POST')) {
            $email = $request->request->getString('email');
            $limit = $this->passwordResetLimiter->create('reset-' . hash('sha256', mb_strtolower(trim($email))))->consume(1);
            if ($limit->isAccepted() && $email !== '') {
                // After the answer has gone out: neither the account lookup nor a synchronous mail may show in the
                // response time whether the address exists.
                $this->dispatcher->addListener(KernelEvents::TERMINATE, fn () => $this->links->requestReset($email));
            }
            $sent = true; // the same answer for every address
        }

        return $this->render('security/password_forgot.html.twig', ['sent' => $sent]);
    }

    #[IsCsrfTokenValid('password_set', methods: ['POST'])]
    #[Route('/password/set/{token}', name: 'app_password_set', methods: ['GET', 'POST'], requirements: ['token' => '[A-Za-z0-9]{16,128}'])]
    public function set(Request $request, string $token): Response
    {
        $user = $this->links->find($token);
        if ($user === null) {
            return $this->render('security/password_set.html.twig', ['valid' => false, 'error' => null], new Response(status: Response::HTTP_NOT_FOUND));
        }

        $error = null;
        if ($request->isMethod('POST')) {
            $password = $request->request->getString('password');
            $min = $user->getTenant() instanceof Tenant ? $this->policy->resolveFor($user->getTenant()) : 8;
            if ($password !== $request->request->getString('password_repeat')) {
                $error = $this->translator->trans('user.password_link.error.mismatch', [], 'user');
            } elseif (mb_strlen($password) < max(8, $min)) {
                $error = $this->translator->trans('user.password_link.error.too_short', ['%min%' => max(8, $min)], 'user');
            } else {
                $this->links->redeem($user, $password);
                $this->addFlash('success', $this->translator->trans('user.password_link.done', [], 'user'));

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('security/password_set.html.twig', ['valid' => true, 'error' => $error], new Response(status: $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /** An administrator sends (or re-sends) the invitation; a new link replaces the old one. */
    #[Route('/admin/users/{id}/invite', name: 'user_management_invite', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(UserVoter::EDIT, subject: 'user')]
    public function invite(User $user, Request $request): Response
    {
        if ($this->isCsrfTokenValid('invite' . $user->getId(), $request->request->getString('_token'))) {
            try {
                $sent = $this->links->invite($user, $this->getUser()?->getUserIdentifier() ?? 'admin');
            } catch (TransportExceptionInterface) {
                $sent = null;
            }
            $this->addFlash($sent === true ? 'success' : 'warning', $this->translator->trans(
                $sent === true ? 'user.password_link.invite.sent' : ($sent === null ? 'user.password_link.invite.failed' : 'user.password_link.invite.unavailable'),
                ['%email%' => $user->getEmail()],
                'user',
            ));
        }

        return $this->redirectToRoute('user_management_show', ['id' => $user->getId()]);
    }
}
