<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\AutosaveResponseTrait;
use App\Entity\User;
use App\Enum\MenuDensity;
use App\Form\UserType;
use App\Security\Persona\Persona;
use App\Security\Persona\PersonaResolver;
use App\Service\AuditLogger;
use App\Service\FileUploadSecurityService;
use App\Service\Reminder\ReminderSettings;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use App\Security\StepUp\CredentialStepUp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    use AutosaveResponseTrait;

    public function __construct(
        private readonly FileUploadSecurityService $fileUploadSecurityService,
        private readonly SluggerInterface $slugger,
        private readonly LoggerInterface $logger,
        private readonly AuditLogger $auditLogger,
        private readonly TranslatorInterface $translator,
        private readonly CredentialStepUp $stepUp,
        private readonly string $uploadsDirectory = 'uploads/users',
    ) {
    }

    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function index(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('profile/index.html.twig', [
            'user' => $user,
            'reminder_digest_hour' => $user->getTenant() !== null
                ? ReminderSettings::digestHour($user->getTenant())
                : ReminderSettings::DEFAULT_DIGEST_HOUR,
        ]);
    }

    #[Route('/profile/edit', name: 'app_profile_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $userPasswordHasher,
        TranslatorInterface $translator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        // Capture old values for audit log
        $oldValues = [
            'first_name' => $user->getFirstName(),
            'last_name' => $user->getLastName(),
            'department' => $user->getDepartment(),
            'job_title' => $user->getJobTitle(),
            'phone_number' => $user->getPhoneNumber(),
            'language' => $user->getLanguage(),
            'timezone' => $user->getTimezone(),
            'has_avatar' => $user->getProfilePicture() !== null,
        ];

        $oldAvatarPath = $user->getProfilePicture();
        $passwordChanged = false;

        $form = $this->createForm(UserType::class, $user, [
            'is_edit' => true,
            'is_profile_edit' => true,
            'password_change_required' => $user->isPasswordChangeRequired(),
        ]);
        $form->handleRequest($request);
        $this->stepUp->guardPasswordChangeForm($form, $user);

        if ($form->isSubmitted() && $form->isValid()) {
            // Handle password change
            $plainPassword = $form->get('plainPassword')->getData();
            if (!empty($plainPassword) && trim((string) $plainPassword) !== '') {
                $hashedPassword = $userPasswordHasher->hashPassword($user, $plainPassword);
                $user->setPassword($hashedPassword);
                $passwordChanged = true;

                $this->addFlash('success', $translator->trans('profile.success.password_changed', [], 'user'));
            }

            // Handle avatar upload
            /** @var UploadedFile|null $avatarFile */
            $avatarFile = $form->get('avatarFile')->getData();
            if ($avatarFile) {
                // The old file is only removed once the new upload passed validation
                // and the new path is persisted (see below).
                $avatarPath = $this->handleAvatarUpload($avatarFile, $user);
                if ($avatarPath) {
                    $user->setProfilePicture($avatarPath);
                    $replacedAvatarPath = $oldAvatarPath;
                }
            }

            $user->setUpdatedAt(new DateTimeImmutable());
            $entityManager->flush();

            if (!empty($replacedAvatarPath)) {
                $this->deleteOldAvatar($replacedAvatarPath);
            }

            // Audit log with before/after values
            $newValues = [
                'first_name' => $user->getFirstName(),
                'last_name' => $user->getLastName(),
                'department' => $user->getDepartment(),
                'job_title' => $user->getJobTitle(),
                'phone_number' => $user->getPhoneNumber(),
                'language' => $user->getLanguage(),
                'timezone' => $user->getTimezone(),
                'has_avatar' => $user->getProfilePicture() !== null,
            ];

            $this->auditLogger->logCustom(
                'profile_updated',
                'User',
                $user->getId(),
                $oldValues,
                $newValues,
                sprintf('User "%s %s" updated their profile', $user->getFirstName(), $user->getLastName())
            );

            if ($passwordChanged) {
                // Other sessions end on their next request (the session token carries the old hash);
                // remember-me cookies and OAuth grants end with it (signature, S41 listener).
                $this->stepUp->auditPasswordChange($user, true);
            }

            $this->addFlash('success', $translator->trans('profile.success.updated', [], 'user'));

            return $this->redirectToRoute('app_profile', ['_locale' => $request->getLocale()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('profile/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/profile/alva-settings', name: 'app_profile_alva_settings', methods: ['POST'])]
    public function alvaSettings(
        Request $request,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('alva_settings_' . $user->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', $translator->trans('common.error', [], 'messages'));
            return $this->redirectToRoute('app_profile', ['_locale' => $request->getLocale()]);
        }

        $enabled = $request->request->getBoolean('alva_companion_enabled', false);
        $size = $request->request->getString('alva_companion_size', 'md');
        $position = $request->request->getString('alva_companion_position', 'bottom-right');

        // Whitelist allowed values
        if (!in_array($size, ['sm', 'md', 'lg'], true)) {
            $size = 'md';
        }
        if (!in_array($position, ['bottom-right', 'bottom-left', 'top-right', 'top-left'], true)) {
            $position = 'bottom-right';
        }

        $user->setAlvaCompanionEnabled($enabled);
        $user->setAlvaCompanionSize($size);
        $user->setAlvaCompanionPosition($position);

        $entityManager->flush();
        if ($this->isAutosave($request)) {
            return $this->autosaved();
        }

        $this->addFlash('success', $translator->trans('user.profile.success.alva_settings', [], 'user'));

        return $this->redirectToRoute('app_profile', ['_locale' => $request->getLocale()]);
    }

    /** Daily deadline digest on/off; urgent statutory deadlines are always sent. */
    #[Route('/profile/reminder-settings', name: 'app_profile_reminder_settings', methods: ['POST'])]
    #[IsCsrfTokenValid('reminder_settings')]
    public function reminderSettings(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $user->setReminderDigestEnabled($request->request->getBoolean('reminder_digest_enabled'));
        $entityManager->flush();
        if ($this->isAutosave($request)) {
            return $this->autosaved();
        }
        $this->addFlash('success', 'user.profile.success.reminder_settings');

        return $this->redirectToRoute('app_profile', ['_locale' => $request->getLocale()]);
    }

    #[Route('/profile/avatar/delete', name: 'app_profile_avatar_delete', methods: ['POST'])]
    public function deleteAvatar(
        Request $request,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($this->isCsrfTokenValid('delete_avatar' . $user->getId(), $request->request->getString('_token'))) {
            $oldAvatarPath = $user->getProfilePicture();

            if ($oldAvatarPath) {
                $this->deleteOldAvatar($oldAvatarPath);
                $user->setProfilePicture(null);
                $user->setUpdatedAt(new DateTimeImmutable());
                $entityManager->flush();

                // Audit log
                $this->auditLogger->logCustom(
                    'profile_avatar_deleted',
                    'User',
                    $user->getId(),
                    ['avatar_path' => $oldAvatarPath],
                    ['avatar_path' => null],
                    sprintf('User "%s %s" deleted their profile avatar', $user->getFirstName(), $user->getLastName())
                );

                $this->addFlash('success', $translator->trans('profile.success.avatar_deleted', [], 'user'));
            }
        }

        return $this->redirectToRoute('app_profile', ['_locale' => $request->getLocale()]);
    }

    /**
     * Handle avatar upload with security validation
     */
    private function handleAvatarUpload(UploadedFile $uploadedFile, User $user): ?string
    {
        try {
            // Security validation using FileUploadSecurityService
            $validation = $this->fileUploadSecurityService->validateImage($uploadedFile);

            if (!$validation['valid']) {
                $this->addFlash('warning', $this->translator->trans('profile.error.avatar_upload_invalid', ['%error%' => (string) $validation['error']], 'user'));
                $this->logger->warning('Avatar upload validation failed', [
                    'user_email' => $user->getEmail(),
                    'error' => $validation['error'],
                ]);
                return null;
            }

            // Generate safe filename
            $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
            $safeFilename = $this->slugger->slug($originalFilename);
            $newFilename = sprintf(
                'user-%d-%s.%s',
                $user->getId() ?: uniqid(),
                uniqid(),
                $uploadedFile->guessExtension()
            );

            // Move file to uploads directory
            $uploadsPath = \App\Util\Param::string($this->getParameter('kernel.project_dir')) . '/public/' . $this->uploadsDirectory;

            // Create directory if it doesn't exist
            if (!is_dir($uploadsPath)) {
                mkdir($uploadsPath, 0755, true);
            }

            $uploadedFile->move($uploadsPath, $newFilename);

            $this->logger->info('Avatar uploaded successfully', [
                'user_email' => $user->getEmail(),
                'filename' => $newFilename,
            ]);

            return $this->uploadsDirectory . '/' . $newFilename;

        } catch (Exception $e) {
            $this->logger->error('Avatar upload failed', [
                'user_email' => $user->getEmail(),
                'error' => $e->getMessage(),
            ]);
            $this->addFlash('warning', 'profile.error.avatar_upload_failed');
            return null;
        }
    }

    /**
     * Delete old avatar file
     */
    private function deleteOldAvatar(string $avatarPath): void
    {
        try {
            // S19: only a file in public/uploads/<folder>/ — the value may come from a restored backup
            $storedFiles = new \App\Service\Upload\StoredFilePath((string) \App\Util\Param::string($this->getParameter('kernel.project_dir')));
            if ($storedFiles->deletePublicUpload($avatarPath, \App\Service\Upload\StoredFilePath::USER_AVATARS)) {
                $this->logger->info('Old avatar deleted', ['path' => $avatarPath]);
            }
        } catch (Exception $e) {
            $this->logger->error('Failed to delete old avatar', [
                'path' => $avatarPath,
                'error' => $e->getMessage(),
            ]);
        }
    }

    #[Route('/preferences/density', name: 'app_preferences_density', methods: ['POST'])]
    public function setDensity(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        if (!$this->isCsrfTokenValid('density_toggle_' . $user->getId(), $request->request->getString('_token'))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }
        $density = MenuDensity::tryFrom($request->request->getString('density', ''));
        if ($density === null) {
            return new JsonResponse(['error' => 'Invalid density value'], Response::HTTP_BAD_REQUEST);
        }
        $user->setMenuDensity($density);
        $entityManager->flush();
        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Dismiss an onboarding banner ({@see _components/_fa_onboarding_banner.html.twig}).
     *
     * The macro has always posted here, but the route did not exist — every page
     * embedding the banner died with "Unable to generate a URL for the named route
     * app_preferences_dismiss" while rendering.
     *
     * `permanent=1` is remembered on the user, `permanent=0` ("Später") only for
     * the current session so the banner returns on the next login.
     */
    #[Route('/preferences/dismiss/{key}', name: 'app_preferences_dismiss', methods: ['POST'], requirements: ['key' => '[a-z0-9_]+'])]
    public function dismissBanner(string $key, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if (!$this->isCsrfTokenValid('dismiss_' . $key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        if ($request->request->getBoolean('permanent')) {
            $state = $user->getMappingOnboardingState();
            $state['dismissed_banners'][$key] = (new \DateTimeImmutable())->format(DATE_ATOM);
            $user->setMappingOnboardingState($state);
            $entityManager->flush();
        } else {
            $request->getSession()->set('onboarding_banner_dismissed_' . $key, true);
        }

        // Turbo rejects a rendered response to a form submit — always redirect.
        $referer = $request->headers->get('referer');

        return $this->redirect($referer ?: $this->generateUrl('app_dashboard', ['_locale' => $request->getLocale()]));
    }

    #[IsGranted('PERSONA_COMPLIANCE')]
    #[Route('/preferences/persona-switch', name: 'app_preferences_persona_switch', methods: ['POST'])]
    public function personaSwitch(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        if (!$this->isCsrfTokenValid('persona_switch_' . $user->getId(), $request->request->getString('_token'))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }
        $persona = $request->request->getString('persona', '');
        // The switcher lands straight on the previewed persona's dashboard
        // (Persona::dashboardRoute()), not only unlocking the current page.
        $previewable = [Persona::CISO, Persona::RISK_MANAGER, Persona::DPO, Persona::ISB, Persona::BCM_OFFICER];
        $locale = $request->getLocale();
        if ($persona === 'revert') {
            $request->getSession()->remove(PersonaResolver::ACTING_AS_SESSION_KEY);
            $this->auditLogger->logCustom('persona_switch_revert', 'User', $user->getId(), ['acting_as' => null], ['acting_as' => null], sprintf('User "%s %s" reverted persona switch', $user->getFirstName(), $user->getLastName()));
            return new JsonResponse([
                'acting_as' => null,
                'redirect' => $this->generateUrl('app_dashboard_compliance_manager', ['_locale' => $locale]),
            ]);
        }
        $target = Persona::fromVoterAttribute($persona);
        if (!in_array($target, $previewable, true)) {
            return new JsonResponse(['error' => 'Invalid persona'], Response::HTTP_BAD_REQUEST);
        }
        $request->getSession()->set(PersonaResolver::ACTING_AS_SESSION_KEY, $persona);
        $this->auditLogger->logCustom('persona_switch', 'User', $user->getId(), ['acting_as' => null], ['acting_as' => $persona], sprintf('User "%s %s" switched to persona %s', $user->getFirstName(), $user->getLastName(), $persona));
        return new JsonResponse([
            'acting_as' => $persona,
            'redirect' => $this->generateUrl($target->dashboardRoute(), ['_locale' => $locale]),
        ]);
    }

}
