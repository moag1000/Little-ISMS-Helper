<?php

declare(strict_types=1);

namespace App\Service;

use DateTime;
use DateTimeImmutable;
use App\Entity\Incident;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Email Notification Service
 *
 * Centralized service for sending ISMS-related email notifications.
 * Implements security best practices including email header injection prevention (OWASP #3).
 *
 * Features:
 * - Incident notifications (creation and updates)
 * - Deadline digests and urgent notices (sendToUser)
 * - Workflow approval notifications
 * - Generic templated email support
 *
 * Security:
 * - Automatic email subject sanitization to prevent header injection
 * - Length limits on email subjects
 * - Control character removal
 */
class EmailNotificationService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly ?TenantEmailBrandingResolver $brandingResolver = null,
        private readonly string $fromEmail = 'noreply@little-isms.local',
        private readonly string $fromName = 'Little ISMS Helper',
        private readonly ?\Symfony\Contracts\Translation\TranslatorInterface $translator = null,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%app.default_locale%')]
        private readonly string $defaultLocale = 'de',
    ) {
    }

    /**
     * Resolves From-Address aus Tenant-Branding (inkl.
     * Ancestor-Kaskade, SystemSettings, Hardcoded-Default). Helper für
     * alle 17+ Send-Methoden.
     */
    private function createFromAddress(?Tenant $tenant = null): Address
    {
        if ($this->brandingResolver instanceof TenantEmailBrandingResolver) {
            $branding = $this->brandingResolver->resolveFor($tenant);
            return new Address($branding->fromAddress, $branding->fromName);
        }
        // Fallback für Tests / frühe DI-Phasen: alte Constructor-Args.
        return new Address($this->fromEmail, $this->fromName);
    }

    /**
     * Subject in the language of the person who receives the mail (their account language, else the instance default),
     * from the translations; without a translator (tests, early wiring) the English fallback text (#1668).
     *
     * @param array<string, string> $params
     */
    private function subjectFor(User|string $to, string $key, array $params, string $fallback): string
    {
        if (!$this->translator instanceof \Symfony\Contracts\Translation\TranslatorInterface) {
            return $fallback;
        }

        return $this->sanitizeEmailSubject($this->translator->trans($key, $params, 'emails', $this->localeOf($to)));
    }

    /** The language the mail is written in: the recipient's account language, else the instance default. */
    private function localeOf(User|string $to): string
    {
        $language = $to instanceof User ? $to->getLanguage() : null;

        return is_string($language) && $language !== '' ? $language : $this->defaultLocale;
    }

    public function sendIncidentNotification(Incident $incident, array $recipients): void
    {
        foreach ($recipients as $recipient) {
            // Security: Sanitize subject to prevent email header injection (OWASP #3 - Injection)
            $safeTitle = $this->sanitizeEmailSubject($incident->getTitle());

            $email = new TemplatedEmail()
                ->from($this->createFromAddress())
                ->to($recipient instanceof User ? $recipient->getEmail() : $recipient)
                ->locale($this->localeOf($recipient))
                ->subject($this->subjectFor($recipient, 'emails.subject.incident_new', ['%title%' => $safeTitle], '[ISMS Alert] New Incident: ' . $safeTitle))
                ->htmlTemplate('emails/incident_notification.html.twig')
                ->context([
                    'incident' => $incident,
                ]);

            $this->mailer->send($email);
        }
    }

    public function sendIncidentUpdateNotification(Incident $incident, array $recipients, string $changeDescription): void
    {
        foreach ($recipients as $recipient) {
            // Security: Sanitize subject to prevent email header injection (OWASP #3 - Injection)
            $safeTitle = $this->sanitizeEmailSubject($incident->getTitle());

            $email = new TemplatedEmail()
                ->from($this->createFromAddress())
                ->to($recipient instanceof User ? $recipient->getEmail() : $recipient)
                ->locale($this->localeOf($recipient))
                ->subject($this->subjectFor($recipient, 'emails.subject.incident_updated', ['%title%' => $safeTitle], '[ISMS Update] Incident Updated: ' . $safeTitle))
                ->htmlTemplate('emails/incident_update.html.twig')
                ->context([
                    'incident' => $incident,
                    'changeDescription' => $changeDescription,
                ]);

            $this->mailer->send($email);
        }
    }

    public function sendGenericNotification(string|\Symfony\Contracts\Translation\TranslatableInterface $subject, string $template, array $context, array $recipients): void
    {
        foreach ($recipients as $recipient) {
            // A translatable subject is written in the language of each recipient (#1668); a plain string is sent as is.
            $text = $subject instanceof \Symfony\Contracts\Translation\TranslatableInterface
                ? ($this->translator instanceof \Symfony\Contracts\Translation\TranslatorInterface ? $subject->trans($this->translator, $this->localeOf($recipient)) : (string) $subject->trans(new \Symfony\Component\Translation\IdentityTranslator()))
                : $subject;
            // Security: Sanitize subject to prevent email header injection (OWASP #3 - Injection)
            $safeSubject = $this->sanitizeEmailSubject($text);

            $email = new TemplatedEmail()
                ->from($this->createFromAddress())
                ->to($recipient instanceof User ? $recipient->getEmail() : $recipient)
                ->locale($this->localeOf($recipient))
                ->subject($safeSubject)
                ->htmlTemplate($template)
                ->context($context);

            $this->mailer->send($email);
        }
    }

    /**
     * One mail to one person, with the organisation's sender branding.
     *
     * @param array<string, mixed> $context
     */
    public function sendToUser(User $user, string $subject, string $template, array $context, ?Tenant $tenant = null): void
    {
        $address = (string) $user->getEmail();
        if ($address === '') {
            return;
        }
        $this->mailer->send(new TemplatedEmail()
            ->from($this->createFromAddress($tenant ?? $user->getTenant()))
            ->to($address)
            ->subject($this->sanitizeEmailSubject($subject))
            ->htmlTemplate($template)
            ->context($context));
    }

    /**
     * Send notification when a workflow step is assigned to approvers
     *
     * @param User[] $recipients
     *
     * @throws TransportExceptionInterface
     */
    public function sendWorkflowAssignmentNotification(WorkflowInstance $workflowInstance, WorkflowStep $workflowStep, array $recipients): void
    {
        foreach ($recipients as $recipient) {
            $safeWorkflowName = $this->sanitizeEmailSubject($workflowInstance->getWorkflow()->getName());
            $safeStepName = $this->sanitizeEmailSubject($workflowStep->getName());

            $email = new TemplatedEmail()
                ->from($this->createFromAddress())
                ->to($recipient->getEmail())
                ->locale($this->localeOf($recipient))
                ->subject($this->subjectFor($recipient, 'emails.subject.approval_needed', ['%step%' => $safeStepName, '%workflow%' => $safeWorkflowName], '[ISMS Action Required] Approval Needed: ' . $safeStepName . ' - ' . $safeWorkflowName))
                ->htmlTemplate('emails/workflow_assignment_notification.html.twig')
                ->context([
                    'instance' => $workflowInstance,
                    'step' => $workflowStep,
                    'recipient' => $recipient,
                ]);

            $this->mailer->send($email);
        }
    }

    /**
     * Send notification for notification-type workflow steps (informational, no approval required)
     *
     * @param User[] $recipients
     * @throws TransportExceptionInterface
     */
    public function sendWorkflowNotificationStepEmail(WorkflowInstance $workflowInstance, WorkflowStep $workflowStep, array $recipients): void
    {
        foreach ($recipients as $recipient) {
            $safeWorkflowName = $this->sanitizeEmailSubject($workflowInstance->getWorkflow()->getName());
            $safeStepName = $this->sanitizeEmailSubject($workflowStep->getName());

            $email = new TemplatedEmail()
                ->from($this->createFromAddress())
                ->to($recipient->getEmail())
                ->locale($this->localeOf($recipient))
                ->subject($this->subjectFor($recipient, 'emails.subject.workflow_update', ['%step%' => $safeStepName, '%workflow%' => $safeWorkflowName], '[ISMS Info] Workflow Update: ' . $safeStepName . ' - ' . $safeWorkflowName))
                ->htmlTemplate('emails/workflow_notification_step.html.twig')
                ->context([
                    'instance' => $workflowInstance,
                    'step' => $workflowStep,
                    'recipient' => $recipient,
                ]);

            $this->mailer->send($email);
        }
    }

    /**
     * Send risk acceptance approval request notification
     * Priority 2.1 - Risk Acceptance Workflow
     *
     * @param Risk $risk Risk entity
     * @param User $user User who needs to approve
     * @param string $approvalLevel 'manager' or 'executive'
     * @throws TransportExceptionInterface
     */
    public function sendRiskAcceptanceRequest(Risk $risk, User $user, string $approvalLevel): void
    {
        $safeTitle = $this->sanitizeEmailSubject($risk->getTitle());

        $templatedEmail = new TemplatedEmail()
            ->from($this->createFromAddress())
            ->to($user->getEmail())
            ->locale($this->localeOf($user))
            ->subject($this->subjectFor($user, 'emails.subject.risk_acceptance_request', ['%title%' => $safeTitle], '[ISMS Action Required] Risk Acceptance Approval: ' . $safeTitle))
            ->htmlTemplate('emails/risk_acceptance_request.html.twig')
            ->context([
                'risk' => $risk,
                'approver' => $user,
                'approval_level' => $approvalLevel,
                'risk_score' => $risk->getResidualRiskLevel(),
                'risk_justification' => $risk->getAcceptanceJustification(),
            ]);

        $this->mailer->send($templatedEmail);
    }

    /**
     * Send risk acceptance approval notification (informational)
     *
     * @param Risk $risk Risk entity
     * @param User $riskOwner Risk owner to notify
     * @param User $approver User who approved the acceptance
     * @throws TransportExceptionInterface
     */
    public function sendRiskAcceptanceApproved(Risk $risk, User $riskOwner, User $approver): void
    {
        $safeTitle = $this->sanitizeEmailSubject($risk->getTitle());

        $templatedEmail = new TemplatedEmail()
            ->from($this->createFromAddress())
            ->to($riskOwner->getEmail())
            ->locale($this->localeOf($riskOwner))
            ->subject($this->subjectFor($riskOwner, 'emails.subject.risk_acceptance_approved', ['%title%' => $safeTitle], '[ISMS Info] Risk Acceptance Approved: ' . $safeTitle))
            ->htmlTemplate('emails/risk_acceptance_approved.html.twig')
            ->context([
                'risk' => $risk,
                'risk_owner' => $riskOwner,
                'approved_by' => $risk->getEffectiveAcceptanceApprovedBy(),
                'approved_at' => $risk->getAcceptanceApprovedAt(),
                'approver' => $approver,
            ]);

        $this->mailer->send($templatedEmail);
    }

    /**
     * Send risk acceptance rejection notification
     *
     * @param Risk $risk Risk entity
     * @param User $riskOwner Risk owner to notify
     * @param string $reason Rejection reason
     * @param User $rejector User who rejected the acceptance
     * @throws TransportExceptionInterface
     */
    public function sendRiskAcceptanceRejected(Risk $risk, User $riskOwner, string $reason, User $rejector): void
    {
        $safeTitle = $this->sanitizeEmailSubject($risk->getTitle());

        $templatedEmail = new TemplatedEmail()
            ->from($this->createFromAddress())
            ->to($riskOwner->getEmail())
            ->locale($this->localeOf($riskOwner))
            ->subject($this->subjectFor($riskOwner, 'emails.subject.risk_acceptance_rejected', ['%title%' => $safeTitle], '[ISMS Alert] Risk Acceptance Rejected: ' . $safeTitle))
            ->htmlTemplate('emails/risk_acceptance_rejected.html.twig')
            ->context([
                'risk' => $risk,
                'risk_owner' => $riskOwner,
                'rejection_reason' => $reason,
                'rejector' => $rejector,
                'rejected_at' => new DateTime(),
            ]);

        $this->mailer->send($templatedEmail);
    }

    /**
     * Send incident escalation notification
     *
     * @param string $severity Escalation level (low, medium, high, critical)
     * @param DateTimeImmutable $slaDeadline SLA deadline for incident response
     * @param string $incidentUrl Absolute URL to incident detail page
     * @throws TransportExceptionInterface
     */
    public function sendIncidentEscalationNotification(
        User $user,
        Incident $incident,
        string $severity,
        DateTimeImmutable $slaDeadline,
        string $incidentUrl
    ): void {
        $safeTitle = $this->sanitizeEmailSubject($incident->getTitle());
        $severityLabel = strtoupper($severity);

        $templatedEmail = new TemplatedEmail()
            ->from($this->createFromAddress())
            ->to($user->getEmail())
            ->locale($this->localeOf($user))
            ->subject($this->subjectFor($user, 'emails.subject.incident_escalation', ['%severity%' => $severityLabel, '%title%' => $safeTitle], "[ISMS Alert - {$severityLabel}] Incident Escalation: {$safeTitle}"))
            ->htmlTemplate('emails/incident_escalation.html.twig')
            ->context([
                'incident' => $incident,
                'recipient' => $user,
                'severity' => $severity,
                'escalation_level' => $severity,
                'sla_deadline' => $slaDeadline,
                'incident_url' => $incidentUrl,
            ]);

        $this->mailer->send($templatedEmail);
    }

    /**
     * Send data breach notification (GDPR Art. 33 + BDSG § 42)
     *
     * Critical: 72h notification deadline
     *
     * @param array $context Must include: incident, deadline, deadline_formatted, hours_remaining
     * @throws TransportExceptionInterface
     */
    public function sendDataBreachNotification(User $user, array $context): void
    {
        $incident = $context['incident'];
        $safeTitle = $this->sanitizeEmailSubject($incident->getTitle());

        $templatedEmail = new TemplatedEmail()
            ->from($this->createFromAddress())
            ->to($user->getEmail())
            ->locale($this->localeOf($user))
            ->subject($this->subjectFor($user, 'emails.subject.data_breach_72h', ['%title%' => $safeTitle], "[URGENT - DATA BREACH] GDPR 72h Notification Required: {$safeTitle}"))
            ->htmlTemplate('emails/data_breach_notification.html.twig')
            ->context(array_merge($context, [
                'recipient' => $user,
            ]));

        $this->mailer->send($templatedEmail);
    }

    /**
     * Security: Sanitize email subject to prevent header injection
     * Removes newlines, carriage returns, control characters, and email header keywords
     */
    private function sanitizeEmailSubject(string $subject): string
    {
        // Remove newlines, carriage returns, and control characters
        $subject = preg_replace('/[\r\n\x00-\x1F\x7F]/', '', $subject);

        // Remove potential email header injection keywords
        $subject = preg_replace('/(Bcc|Cc|To|From|Subject|Content-Type|MIME-Version):/i', '', (string) $subject);

        // Limit length to prevent overly long subjects
        $subject = mb_substr((string) $subject, 0, 255);

        return trim($subject);
    }
}
