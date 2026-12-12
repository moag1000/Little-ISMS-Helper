<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\VersionedTrait;
use App\Util\ImmutableDate;
use App\Repository\ScheduledReportRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Scheduled Report Entity
 *
 * Stores configuration for automated report generation and delivery.
 * Reports can be scheduled daily, weekly, or monthly and sent via email.
 * Must be manually activated by an administrator.
 */
#[ORM\Entity(repositoryClass: ScheduledReportRepository::class)]
#[ORM\Table(name: 'scheduled_report')]
#[ORM\Index(name: 'idx_scheduled_report_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_scheduled_report_active', columns: ['is_active'])]
#[ORM\Index(name: 'idx_scheduled_report_next_run', columns: ['next_run_at'])]
#[ORM\HasLifecycleCallbacks]
class ScheduledReport
{
    use VersionedTrait;

    public const TYPE_EXECUTIVE = 'executive';
    public const TYPE_RISK = 'risk';
    public const TYPE_BCM = 'bcm';
    public const TYPE_COMPLIANCE = 'compliance';
    public const TYPE_AUDIT = 'audit';
    public const TYPE_ASSETS = 'assets';
    public const TYPE_GDPR = 'gdpr';
    public const TYPE_PORTFOLIO = 'portfolio';  // WS-7: cross-framework matrix
    public const TYPE_BOARD = 'board';

    /** Report type => module it reports on; types not listed only need the core (S16). */
    public const TYPE_MODULES = [
        self::TYPE_RISK => 'risks',
        self::TYPE_BCM => 'bcm',
        self::TYPE_COMPLIANCE => 'compliance',
        self::TYPE_AUDIT => 'audits',
        self::TYPE_ASSETS => 'assets',
        self::TYPE_GDPR => 'privacy',
        self::TYPE_PORTFOLIO => 'portfolio_reports',
    ];

    /** Outcome of the last run (lastRunStatus). */
    public const RUN_FAILED = 0;
    public const RUN_SENT = 1;
    public const RUN_SKIPPED = 2;

    /** Longest wait between two retries of a failing report, in hours (S32: no hourly retry flood). */
    public const MAX_RETRY_HOURS = 24;

    public const SCHEDULE_DAILY = 'daily';
    public const SCHEDULE_WEEKLY = 'weekly';
    public const SCHEDULE_MONTHLY = 'monthly';

    public const FORMAT_PDF = 'pdf';
    public const FORMAT_EXCEL = 'excel';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private ?string $name = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [
        self::TYPE_EXECUTIVE,
        self::TYPE_RISK,
        self::TYPE_BCM,
        self::TYPE_COMPLIANCE,
        self::TYPE_AUDIT,
        self::TYPE_ASSETS,
        self::TYPE_GDPR,
        self::TYPE_PORTFOLIO,
        self::TYPE_BOARD,
    ])]
    private ?string $reportType = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [
        self::SCHEDULE_DAILY,
        self::SCHEDULE_WEEKLY,
        self::SCHEDULE_MONTHLY,
    ])]
    private ?string $schedule = null;

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [self::FORMAT_PDF, self::FORMAT_EXCEL])]
    private ?string $format = self::FORMAT_PDF;

    #[ORM\Column(type: Types::JSON)]
    #[Assert\NotBlank]
    private array $recipients = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private bool $isActive = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $nextRunAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $lastRunStatus = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastRunMessage = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $preferredTime = null;

    #[ORM\Column(nullable: true)]
    private ?int $dayOfWeek = null;

    #[ORM\Column(nullable: true)]
    private ?int $dayOfMonth = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: ['de', 'en'])]
    private ?string $locale = 'de';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy = null;

    #[ORM\Column]
    private ?int $tenantId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * ISB MINOR-4: timestamp of the most recent successful
     * Symfony-mailer TLS pre-flight before a send attempt.
     */
    // @evidence-ok: result of the TLS probe of the mail transport (machine)
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $tlsVerifiedAt = null;

    /** Failed runs in a row; drives the retry back-off and is reset by the next sent or skipped run (S32). */
    #[ORM\Column(options: ['default' => 0])]
    private int $failedRuns = 0;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getReportType(): ?string
    {
        return $this->reportType;
    }

    public function setReportType(?string $reportType): static
    {
        $this->reportType = $reportType;
        return $this;
    }

    public function getSchedule(): ?string
    {
        return $this->schedule;
    }

    public function setSchedule(?string $schedule): static
    {
        $this->schedule = $schedule;
        return $this;
    }

    public function getFormat(): ?string
    {
        return $this->format;
    }

    public function setFormat(?string $format): static
    {
        $this->format = $format;
        return $this;
    }

    public function getRecipients(): array
    {
        return $this->recipients;
    }

    public function setRecipients(array $recipients): static
    {
        $this->recipients = $recipients;
        return $this;
    }

    public function addRecipient(string $email): static
    {
        if (!in_array($email, $this->recipients, true)) {
            $this->recipients[] = $email;
        }
        return $this;
    }

    public function removeRecipient(string $email): static
    {
        $this->recipients = array_filter($this->recipients, fn ($r) => $r !== $email);
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getLastRunAt(): ?DateTimeImmutable
    {
        return $this->lastRunAt;
    }

    public function setLastRunAt(?DateTimeInterface $lastRunAt): static
    {
        $this->lastRunAt = ImmutableDate::of($lastRunAt);
        return $this;
    }

    public function getNextRunAt(): ?DateTimeImmutable
    {
        return $this->nextRunAt;
    }

    public function setNextRunAt(?DateTimeInterface $nextRunAt): static
    {
        $this->nextRunAt = ImmutableDate::of($nextRunAt);
        return $this;
    }

    public function getLastRunStatus(): ?int
    {
        return $this->lastRunStatus;
    }

    public function setLastRunStatus(?int $lastRunStatus): static
    {
        $this->lastRunStatus = $lastRunStatus;
        return $this;
    }

    public function getLastRunMessage(): ?string
    {
        return $this->lastRunMessage;
    }

    public function setLastRunMessage(?string $lastRunMessage): static
    {
        $this->lastRunMessage = $lastRunMessage;
        return $this;
    }

    public function getPreferredTime(): ?DateTimeImmutable
    {
        return $this->preferredTime;
    }

    public function setPreferredTime(?DateTimeInterface $preferredTime): static
    {
        $this->preferredTime = ImmutableDate::of($preferredTime);
        return $this;
    }

    public function getDayOfWeek(): ?int
    {
        return $this->dayOfWeek;
    }

    public function setDayOfWeek(?int $dayOfWeek): static
    {
        $this->dayOfWeek = $dayOfWeek;
        return $this;
    }

    public function getDayOfMonth(): ?int
    {
        return $this->dayOfMonth;
    }

    public function setDayOfMonth(?int $dayOfMonth): static
    {
        $this->dayOfMonth = $dayOfMonth;
        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;
        return $this;
    }

    public function getTenantId(): ?int
    {
        return $this->tenantId;
    }

    public function setTenantId(?int $tenantId): static
    {
        $this->tenantId = $tenantId;
        return $this;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getTlsVerifiedAt(): ?DateTimeImmutable
    {
        return $this->tlsVerifiedAt;
    }

    public function setTlsVerifiedAt(?DateTimeInterface $tlsVerifiedAt): static
    {
        $this->tlsVerifiedAt = ImmutableDate::of($tlsVerifiedAt);
        return $this;
    }

    public function getFailedRuns(): int
    {
        return $this->failedRuns;
    }

    /**
     * A run that sent the report or skipped it on purpose: the failure streak ends, the next run is the regular one.
     */
    public function recordRun(int $status, string $message): void
    {
        $this->lastRunAt = new DateTimeImmutable();
        $this->lastRunStatus = $status;
        $this->lastRunMessage = $message;
        $this->failedRuns = 0;
        $this->calculateNextRunAt();
    }

    /**
     * A failed run: retried after 1, 2, 4, … hours (at most MAX_RETRY_HOURS), never later than the regular next run,
     * so a broken report neither mails the same recipients every hour nor floods the audit log.
     */
    public function recordFailure(string $message): void
    {
        $this->lastRunAt = new DateTimeImmutable();
        $this->lastRunStatus = self::RUN_FAILED;
        $this->lastRunMessage = $message;
        $this->failedRuns++;
        $this->calculateNextRunAt();
        $hours = min(self::MAX_RETRY_HOURS, 2 ** min($this->failedRuns - 1, 5));
        $retry = (new DateTimeImmutable())->modify(sprintf('+%d hours', $hours));
        if ($this->nextRunAt === null || $retry < $this->nextRunAt) {
            $this->nextRunAt = $retry;
        }
    }

    /**
     * Calculate next run time based on schedule configuration
     */
    public function calculateNextRunAt(?DateTimeImmutable $now = null): void
    {
        $now ??= new DateTimeImmutable();
        $preferredTime = $this->preferredTime ?? new DateTimeImmutable('08:00:00');

        $next = $now->setTime(
            (int) $preferredTime->format('H'),
            (int) $preferredTime->format('i'),
            0
        );

        switch ($this->schedule) {
            case self::SCHEDULE_DAILY:
                if ($next <= $now) {
                    $next = $next->modify('+1 day');
                }
                break;

            case self::SCHEDULE_WEEKLY:
                $targetDay = $this->dayOfWeek ?? 1; // Default: Monday
                $currentDay = (int) $now->format('N');
                $daysUntilTarget = ($targetDay - $currentDay + 7) % 7;

                if ($daysUntilTarget === 0 && $next <= $now) {
                    $daysUntilTarget = 7;
                }

                $next = $next->modify("+{$daysUntilTarget} days");
                break;

            case self::SCHEDULE_MONTHLY:
                $targetDay = $this->dayOfMonth ?? 1; // Default: 1st of month
                $next = $next->setDate((int) $next->format('Y'), (int) $next->format('m'), min($targetDay, (int) $next->format('t')));

                if ($next <= $now) {
                    // "first day of next month", not "+1 month": from the 31st, +1 month
                    // overflows into the month after (31 Jan → 3 Mar) and skipped February.
                    $next = $next->modify('first day of next month');
                    $next = $next->setDate((int) $next->format('Y'), (int) $next->format('m'), min($targetDay, (int) $next->format('t')));
                }
                break;
        }

        $this->nextRunAt = $next;
    }

    /**
     * Check if this report is due to run
     */
    public function isDue(): bool
    {
        if (!$this->isActive || $this->nextRunAt === null) {
            return false;
        }

        return $this->nextRunAt <= new DateTimeImmutable();
    }

    /**
     * Get available report types
     */
    public static function getReportTypes(): array
    {
        return [
            self::TYPE_EXECUTIVE => 'Executive Summary',
            self::TYPE_RISK => 'Risk Management',
            self::TYPE_BCM => 'Business Continuity',
            self::TYPE_COMPLIANCE => 'Compliance Status',
            self::TYPE_AUDIT => 'Audit Management',
            self::TYPE_ASSETS => 'Asset Inventory',
            self::TYPE_GDPR => 'Data Protection (GDPR)',
            self::TYPE_PORTFOLIO => 'Cross-Framework Portfolio',
            self::TYPE_BOARD => 'Board One-Pager',
        ];
    }

    /**
     * Get available schedules
     */
    public static function getSchedules(): array
    {
        return [
            self::SCHEDULE_DAILY => 'Daily',
            self::SCHEDULE_WEEKLY => 'Weekly',
            self::SCHEDULE_MONTHLY => 'Monthly',
        ];
    }

    /**
     * Get available formats
     */
    public static function getFormats(): array
    {
        return [
            self::FORMAT_PDF => 'PDF',
            self::FORMAT_EXCEL => 'Excel',
        ];
    }

    /**
     * Get days of week
     */
    public static function getDaysOfWeek(): array
    {
        return [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];
    }

    // ── WS-7: payload for portfolio reports (frameworks list) ──────────────
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    public function getPayload(): ?array
    {
        return $this->payload;
    }

    public function setPayload(?array $payload): self
    {
        $this->payload = $payload;
        return $this;
    }

    /** @return list<string> */
    public function getFrameworks(): array
    {
        return array_values(array_filter(array_map('strval', (array) ($this->payload['frameworks'] ?? []))));
    }

    public function setFrameworks(array $codes): self
    {
        $this->payload = array_merge($this->payload ?? [], ['frameworks' => array_values($codes)]);
        return $this;
    }
}
