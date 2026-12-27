<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ScheduledReport;
use App\Form\Trait\ModuleAwareFormTrait;
use App\Service\Mail\RecipientFilter;
use App\Service\ModuleConfigurationService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ScheduledReportType extends AbstractType implements SectionMapInterface
{
    use ModuleAwareFormTrait;

    public function __construct(
        private readonly RecipientFilter $recipientFilter,
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly \Symfony\Contracts\Translation\TranslatorInterface $translator,
    ) {
    }

    /**
     * Report types whose module is active (S16): a GDPR report needs `privacy`, a BCM
     * report `bcm`, … (ScheduledReport::TYPE_MODULES). A stored type of a module that
     * was switched off stays selectable so editing the report does not fail.
     *
     * @return array<string, string> label => type
     */
    private function reportTypeChoices(?string $current): array
    {
        $choices = [];
        foreach (ScheduledReport::getReportTypes() as $type => $label) {
            $module = ScheduledReport::TYPE_MODULES[$type] ?? null;
            if ($module === null || $type === $current || $this->isModuleActive($module)) {
                $choices[$label] = $type;
            }
        }

        return $choices;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $current = $options['data'] instanceof ScheduledReport ? $options['data']->getReportType() : null;
        $builder
            ->add('name', TextType::class, [
                'label' => 'scheduled_report.form.name',
                'attr' => ['placeholder' => 'scheduled_report.form.name_placeholder'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 3, max: 255),
                ],
            ])
            ->add('reportType', ChoiceType::class, [
                'label' => 'scheduled_report.form.report_type',
                'choices' => $this->reportTypeChoices($current),
                'placeholder' => 'scheduled_report.form.select_type',
            ])
            ->add('schedule', ChoiceType::class, [
                'label' => 'scheduled_report.form.schedule',
                'choices' => [
                    'scheduled_report.schedule.daily' => ScheduledReport::SCHEDULE_DAILY,
                    'scheduled_report.schedule.weekly' => ScheduledReport::SCHEDULE_WEEKLY,
                    'scheduled_report.schedule.monthly' => ScheduledReport::SCHEDULE_MONTHLY,
                ],
            ])
            ->add('format', ChoiceType::class, [
                'label' => 'scheduled_report.form.format',
                'choices' => [
                    'PDF' => ScheduledReport::FORMAT_PDF,
                    'Excel' => ScheduledReport::FORMAT_EXCEL,
                ],
                'expanded' => true,
            ])
            ->add('preferredTime', TimeType::class, [
                'input' => 'datetime_immutable',
                'label' => 'scheduled_report.form.preferred_time',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'scheduled_report.form.preferred_time_help',
            ])
            ->add('dayOfWeek', ChoiceType::class, [
                'label' => 'scheduled_report.form.day_of_week',
                'choices' => array_flip(ScheduledReport::getDaysOfWeek()),
                'required' => false,
                'placeholder' => 'scheduled_report.form.select_day',
                'help' => 'scheduled_report.form.day_of_week_help',
            ])
            ->add('dayOfMonth', ChoiceType::class, [
                'label' => 'scheduled_report.form.day_of_month',
                'choices' => array_combine(range(1, 28), range(1, 28)),
                'required' => false,
                'placeholder' => 'scheduled_report.form.select_day',
                'help' => 'scheduled_report.form.day_of_month_help',
            ])
            ->add('recipientsText', TextareaType::class, [
                'label' => 'scheduled_report.form.recipients',
                'mapped' => false,
                'required' => true,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'scheduled_report.form.recipients_placeholder',
                ],
                'help' => 'scheduled_report.form.recipients_help',
                'constraints' => [
                    new Assert\NotBlank(),
                ],
            ])
            ->add('locale', ChoiceType::class, [
                'label' => 'scheduled_report.form.locale',
                'choices' => [
                    'Deutsch' => 'de',
                    'English' => 'en',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'scheduled_report.form.description',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);

        // Pre-populate recipientsText from recipients array
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $report = $event->getData();
            $form = $event->getForm();

            if ($report instanceof ScheduledReport) {
                $recipients = $report->getRecipients();
                $form->get('recipientsText')->setData(implode("\n", $recipients));
            }
        });

        // Parse recipientsText to recipients array on submit, then enforce the
        // ISB MINOR-4 tenant + role gate (DSGVO Art. 32, ISO 27001 A.5.34).
        // Priority 10 → runs BEFORE Symfony's ValidationListener so that the
        // entity-level Assert\NotBlank on `recipients` sees the parsed list.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $report = $event->getData();
            $form = $event->getForm();

            if (!$report instanceof ScheduledReport) {
                return;
            }

            $recipientsText = (string) $form->get('recipientsText')->getData();
            if ($recipientsText === '' && $form->get('recipientsText')->getViewData() !== null) {
                $recipientsText = (string) $form->get('recipientsText')->getViewData();
            }
            $candidates = array_values(array_filter(
                array_map('trim', preg_split('/[\n,;]+/', $recipientsText) ?: []),
                static fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
            ));

            $tenantId = $report->getTenantId();
            $accepted = [];

            foreach ($candidates as $email) {
                if ($tenantId === null) {
                    // Without a tenant we cannot validate; keep the email so the
                    // parent NotBlank still passes but the service-layer filter
                    // will reject at send time.
                    $accepted[] = $email;
                    continue;
                }

                $reason = $this->recipientFilter->validateSingle($email, $tenantId, $report->getReportType());
                if ($reason === null) {
                    $accepted[] = $email;
                    continue;
                }

                $key = match ($reason) {
                    RecipientFilter::REASON_ROLE_TOO_LOW => 'form.recipient.role_too_low',
                    RecipientFilter::REASON_CROSS_TENANT => 'form.recipient.cross_tenant_forbidden',
                    RecipientFilter::REASON_INACTIVE => 'form.recipient.inactive',
                    default => 'form.recipient.unknown_user',
                };

                $form->get('recipientsText')->addError(
                    new \Symfony\Component\Form\FormError(
                        $this->translator->trans($key, ['{email}' => $email], 'scheduled_reports'),
                        $key,
                        ['{email}' => $email],
                    ),
                );
            }

            $report->setRecipients($accepted);
        }, 10);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ScheduledReport::class,
            'translation_domain' => 'scheduled_reports',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'   => ['name', 'description', 'reportType'],
            'schedule'   => ['schedule', 'preferredTime', 'dayOfWeek', 'dayOfMonth'],
            'recipients' => ['recipientsText'],
            'defaults'   => ['format', 'locale'],
        ];
    }
}
