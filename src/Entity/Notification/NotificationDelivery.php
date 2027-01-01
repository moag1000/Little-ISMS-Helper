<?php

declare(strict_types=1);

namespace App\Entity\Notification;

use App\Attribute\OnlyCalledFrom;
use App\Entity\Tenant;
use App\Enum\NotificationDeliveryStatus;
use App\Repository\Notification\NotificationDeliveryRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: NotificationDeliveryRepository::class)]
#[ORM\Table(name: 'notification_delivery')]
#[ORM\Index(name: 'idx_notif_delivery_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_notif_delivery_status', columns: ['status'])]
#[ORM\Index(name: 'idx_notif_delivery_rule', columns: ['rule_id'])]
#[ORM\Index(name: 'idx_notif_delivery_attempted', columns: ['attempted_at'])]
class NotificationDelivery
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_SENT      = 'sent';
    // `delivered` records the positive
    // end-to-end ACK from the receiver (read-receipt, webhook ACK body, SMTP
    // 250). Distinct from `sent` which only means "handed off to transport".
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED    = 'failed';
    public const STATUS_RETRYING  = 'retrying';
    // `archived` is the post-retention
    // terminal state (kept for forensic audit, hidden from dashboards).
    public const STATUS_ARCHIVED       = 'archived';
    /**
     * Digest mode — delivery is queued for batching; the
     * `app:notification:send-digests` command collects all rows
     * with this status per channel and sends ONE batched email.
     */
    public const STATUS_PENDING_DIGEST = 'pending_digest';

    /** Minutes to wait after attempt 1, 2, 3 and 4 before the next one; then the delivery is `failed` for good. */
    public const BACKOFF_MINUTES = [15, 60, 240, 720];

    public const VALID_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SENT,
        self::STATUS_DELIVERED,
        self::STATUS_FAILED,
        self::STATUS_RETRYING,
        self::STATUS_ARCHIVED,
        self::STATUS_PENDING_DIGEST,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\ManyToOne(targetEntity: NotificationRule::class)]
    #[ORM\JoinColumn(name: 'rule_id', nullable: false, onDelete: 'CASCADE')]
    private ?NotificationRule $rule = null;

    #[ORM\ManyToOne(targetEntity: NotificationChannel::class)]
    #[ORM\JoinColumn(name: 'channel_id', nullable: false, onDelete: 'CASCADE')]
    private ?NotificationChannel $channel = null;

    #[ORM\Column(length: 32)]
    #[Assert\Choice(callback: [\App\Enum\NotificationDeliveryStatus::class, 'values'])]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column]
    private int $retries = 0;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'response_payload', type: Types::JSON, nullable: true)]
    private ?array $responsePayload = null;

    #[ORM\Column(name: 'attempted_at')]
    private ?DateTimeImmutable $attemptedAt = null;

    #[ORM\Column(name: 'delivered_at', nullable: true)]
    private ?DateTimeImmutable $deliveredAt = null;

    #[ORM\Column(name: 'error_message', type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    /**
     * Digest mode — snapshot of the entity state at dispatch time.
     * Stored so that the digest command can reconstruct the notification body
     * without needing the original Messenger message (which is gone by then).
     * Only populated when `status = pending_digest`; null for immediate sends.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'payload', type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    /**
     * Optimistic-lock guard for concurrent
     * lifecycle transitions (e.g. retry-scheduler racing the read-receipt
     * webhook). Surfaces as HTTP 409 via OptimisticLockException in the
     * LifecycleService HTTP path.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: Types::INTEGER, options: ['default' => 0])]
    private int $lockVersion = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }
    public function setTenant(?Tenant $tenant): static
    {
        $this->tenant = $tenant;
        return $this;
    }

    public function getRule(): ?NotificationRule
    {
        return $this->rule;
    }
    public function setRule(?NotificationRule $rule): static
    {
        $this->rule = $rule;
        return $this;
    }

    public function getChannel(): ?NotificationChannel
    {
        return $this->channel;
    }
    public function setChannel(?NotificationChannel $channel): static
    {
        $this->channel = $channel;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Marking-store mutator for the `notification_delivery_lifecycle`.
     *
     * Direct setStatus() is acceptable
     * on the hot path (channel adapters call markSent/markFailed which delegate
     * here) because the channel-bound dispatch loop is a single-actor flow,
     * not a multi-stage approval chain. The `LifecycleService::transition()`
     * facade is preferred for state changes that originate OUTSIDE the
     * channel-dispatch flow (read-receipt ingestion, retention-archival cron,
     * manual operator archival).
     *
     * Accepts both enum and string so new code can pass the typed enum while
     * existing string-passing callers keep working unchanged.
     */
    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(NotificationDeliveryStatus|string $status): static
    {
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /**
     * Optimistic-lock version exposed
     * for the LifecycleService HTTP 409 path.
     */
    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?NotificationDeliveryStatus
    {
        return NotificationDeliveryStatus::tryFrom($this->status);
    }

    public function getRetries(): int
    {
        return $this->retries;
    }
    public function setRetries(int $retries): static
    {
        $this->retries = $retries;
        return $this;
    }
    public function incrementRetries(): static
    {
        $this->retries++;
        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getResponsePayload(): ?array
    {
        return $this->responsePayload;
    }

    /** @param array<string, mixed>|null $responsePayload */
    public function setResponsePayload(?array $responsePayload): static
    {
        $this->responsePayload = $responsePayload;
        return $this;
    }

    public function getAttemptedAt(): ?DateTimeImmutable
    {
        return $this->attemptedAt;
    }
    public function setAttemptedAt(?DateTimeImmutable $attemptedAt): static
    {
        $this->attemptedAt = $attemptedAt;
        return $this;
    }

    public function getDeliveredAt(): ?DateTimeImmutable
    {
        return $this->deliveredAt;
    }
    public function setDeliveredAt(?DateTimeImmutable $deliveredAt): static
    {
        $this->deliveredAt = $deliveredAt;
        return $this;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }
    public function setErrorMessage(?string $errorMessage): static
    {
        $this->errorMessage = $errorMessage;
        return $this;
    }

    public function markSent(array $responsePayload = []): static
    {
        $this->status = self::STATUS_SENT;
        $this->deliveredAt = new DateTimeImmutable();
        $this->responsePayload = $responsePayload;
        return $this;
    }

    /**
     * A failure that may pass by itself (mail server down, webhook receiver answered 5xx or timed
     * out). The delivery waits in `retrying` with a snapshot of what to send; after the last
     * attempt of BACKOFF_MINUTES it ends as `failed` like any permanent failure.
     *
     * @param array<string, mixed> $responsePayload
     * @param array<string, mixed> $entityState what the channel needs to deliver again
     */
    public function markRetryable(string $errorMessage, array $responsePayload, array $entityState): static
    {
        if ($this->retries >= count(self::BACKOFF_MINUTES)) {
            $this->payload = null;

            return $this->markFailed($errorMessage, $responsePayload);
        }
        $this->status = self::STATUS_RETRYING;
        $this->errorMessage = $errorMessage;
        $this->responsePayload = $responsePayload;
        $this->payload = $entityState;
        $this->attemptedAt = new DateTimeImmutable();
        $this->retries++;

        return $this;
    }

    /** When the next attempt is due; null unless the delivery waits in `retrying`. */
    public function nextAttemptAt(): ?DateTimeImmutable
    {
        if ($this->status !== self::STATUS_RETRYING || $this->attemptedAt === null || $this->retries < 1) {
            return null;
        }
        $minutes = self::BACKOFF_MINUTES[min($this->retries, count(self::BACKOFF_MINUTES)) - 1];

        return $this->attemptedAt->modify(sprintf('+%d minutes', $minutes));
    }

    public function markFailed(string $errorMessage, array $responsePayload = []): static
    {
        $this->status = self::STATUS_FAILED;
        $this->errorMessage = $errorMessage;
        $this->responsePayload = $responsePayload;
        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    /** @param array<string, mixed>|null $payload */
    public function setPayload(?array $payload): static
    {
        $this->payload = $payload;
        return $this;
    }

    /**
     * Digest mode — mark this delivery as queued for batching.
     * Stores the entityState snapshot so the digest command can render the body.
     *
     * @param array<string, mixed> $entityState
     */
    public function markQueuedForDigest(array $entityState): static
    {
        $this->status  = self::STATUS_PENDING_DIGEST;
        $this->payload = $entityState;
        return $this;
    }
}
