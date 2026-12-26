<?php

declare(strict_types=1);

namespace App\Entity\Notification;

use App\Entity\Tenant;
use App\Entity\Trait\VersionedTrait;
use App\Entity\User;
use App\Repository\Notification\NotificationRuleRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: NotificationRuleRepository::class)]
#[ORM\Table(name: 'notification_rule')]
#[ORM\Index(name: 'idx_notif_rule_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_notif_rule_event_type', columns: ['event_type'])]
#[ORM\Index(name: 'idx_notif_rule_active', columns: ['is_active'])]
#[ORM\HasLifecycleCallbacks]
class NotificationRule
{
    use VersionedTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(name: 'event_type', length: 80)]
    #[Assert\Choice(choices: [
        'data_breach.created', 'data_breach.severity_changed', 'incident.created', 'incident.severity_high',
        'risk.created', 'risk.score_critical', 'control.evidence_expired', 'audit.finding_created',
        'document.approval_required',
    ])]
    private string $eventType = '';

    /** @var array<int, mixed> persisted JSON — elements are expected to be arrays, but legacy rows may hold strays */
    #[ORM\Column(type: Types::JSON)]
    private array $conditions = [];

    #[ORM\Column(name: 'severity_filter', length: 32, nullable: true)]
    #[Assert\Choice(choices: ['low', 'medium', 'high', 'critical'])]
    private ?string $severityFilter = null;

    #[ORM\Column(name: 'is_active')]
    private bool $isActive = true;

    #[ORM\Column(name: 'evaluation_count')]
    private int $evaluationCount = 0;

    #[ORM\Column(name: 'last_evaluated_at', nullable: true)]
    private ?DateTimeImmutable $lastEvaluatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true)]
    private ?User $createdBy = null;

    #[ORM\Column(name: 'created_at')]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at')]
    private ?DateTimeImmutable $updatedAt = null;

    /** @var Collection<int, NotificationChannel> */
    #[ORM\ManyToMany(targetEntity: NotificationChannel::class, inversedBy: 'rules')]
    #[ORM\JoinTable(
        name: 'notification_rule_channel',
        joinColumns: [new ORM\JoinColumn(name: 'rule_id', referencedColumnName: 'id', onDelete: 'CASCADE')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', onDelete: 'CASCADE')],
    )]
    private Collection $channels;

    public function __construct()
    {
        $this->channels = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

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

    public function getName(): string
    {
        return $this->name;
    }
    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    /** Event-type prefix => module the event belongs to (S32: no notification outlives its module). */
    public const EVENT_MODULES = [
        'data_breach.' => 'privacy',
        'incident.' => 'incidents',
        'risk.' => 'risks',
        'control.' => 'controls',
        'audit.' => 'audits',
    ];

    public static function moduleOfEvent(string $eventType): ?string
    {
        foreach (self::EVENT_MODULES as $prefix => $module) {
            if (str_starts_with($eventType, $prefix)) {
                return $module;
            }
        }

        return null;
    }
    public function setEventType(string $eventType): static
    {
        $this->eventType = $eventType;
        return $this;
    }

    /** @return array<int, array<string, mixed>> */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /** @param array<int, array<string, mixed>> $conditions */
    public function setConditions(array $conditions): static
    {
        $this->conditions = $conditions;
        return $this;
    }

    /**
     * The condition rows without the optional `{"_logic": "or"}` directive —
     * what the rule form edits (NotificationRuleEvaluator reads both).
     *
     * @return list<array<string, mixed>>
     */
    public function getConditionRows(): array
    {
        return array_values(array_filter(
            $this->conditions,
            static fn (mixed $c): bool => is_array($c) && !array_key_exists('_logic', $c),
        ));
    }

    /** @param iterable<array<string, mixed>> $rows */
    public function setConditionRows(iterable $rows): static
    {
        $logic = $this->getConditionLogic();
        $this->conditions = [];
        foreach ($rows as $row) {
            $this->conditions[] = $row;
        }

        return $this->setConditionLogic($logic);
    }

    /** 'and' (every condition must match, the default) or 'or' (any condition). */
    public function getConditionLogic(): string
    {
        foreach ($this->conditions as $c) {
            if (is_array($c) && isset($c['_logic'])) {
                return strtolower((string) $c['_logic']) === 'or' ? 'or' : 'and';
            }
        }

        return 'and';
    }

    public function setConditionLogic(string $logic): static
    {
        $rows = $this->getConditionRows();
        $this->conditions = strtolower($logic) === 'or' ? [['_logic' => 'or'], ...$rows] : $rows;

        return $this;
    }

    public function getSeverityFilter(): ?string
    {
        return $this->severityFilter;
    }
    public function setSeverityFilter(?string $severityFilter): static
    {
        $this->severityFilter = $severityFilter;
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

    public function getEvaluationCount(): int
    {
        return $this->evaluationCount;
    }
    public function setEvaluationCount(int $evaluationCount): static
    {
        $this->evaluationCount = $evaluationCount;
        return $this;
    }
    public function incrementEvaluationCount(): static
    {
        $this->evaluationCount++;
        return $this;
    }

    public function getLastEvaluatedAt(): ?DateTimeImmutable
    {
        return $this->lastEvaluatedAt;
    }
    public function setLastEvaluatedAt(?DateTimeImmutable $lastEvaluatedAt): static
    {
        $this->lastEvaluatedAt = $lastEvaluatedAt;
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

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return Collection<int, NotificationChannel> */
    public function getChannels(): Collection
    {
        return $this->channels;
    }

    public function addChannel(NotificationChannel $channel): static
    {
        if (!$this->channels->contains($channel)) {
            $this->channels->add($channel);
        }
        return $this;
    }

    public function removeChannel(NotificationChannel $channel): static
    {
        $this->channels->removeElement($channel);
        return $this;
    }
}
