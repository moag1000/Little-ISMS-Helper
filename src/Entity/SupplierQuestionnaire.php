<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\ApiReadOnlyEvidence;
use App\Attribute\OnlyCalledFrom;
use App\Repository\SupplierQuestionnaireRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Security\Token\PublicLinkToken;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Outbound supplier security questionnaire (the counterpart to the
 * inbound Answer-Library).
 *
 * A tenant sends a questionnaire to a supplier via a signed public link; the
 * supplier answers it in an unauthenticated portal (no login). Only this token
 * surface is public — guarded by a constant-time token compare, mirroring the
 * Trust-Center pattern.
 */
#[ORM\Entity(repositoryClass: SupplierQuestionnaireRepository::class)]
#[ORM\Table(name: 'supplier_questionnaires')]
class SupplierQuestionnaire
{
    public const string STATUS_DRAFT = 'draft';
    public const string STATUS_SENT = 'sent';
    public const string STATUS_COMPLETED = 'completed';
    public const string STATUS_REVIEWED = 'reviewed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Supplier $supplier = null;

    #[ORM\Column(length: 200)]
    private string $title = 'Security questionnaire';

    /** SHA-256 of the link token (S37b, T18) — the token itself is never stored. */
    #[ORM\Column(name: 'public_token', length: 64, unique: true)]
    private string $publicToken;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: [self::STATUS_DRAFT, self::STATUS_SENT, self::STATUS_COMPLETED, self::STATUS_REVIEWED])]
    private string $status = self::STATUS_DRAFT;

    /**
     * Optimistic lock for the lifecycle (LifecycleController answers a
     * stale lock_version with HTTP 409).
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: Types::INTEGER, options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * Ordered list of questions: [{id, text}, ...].
     *
     * @var list<array{id: string, text: string}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $questions = [];

    /**
     * Supplier answers keyed by question id: {questionId: answerText}.
     *
     * @var array<string, string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $answers = [];

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'sent_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable', nullable: true)]
    #[ApiReadOnlyEvidence('supplier submits the questionnaire (S26)')]
    private ?DateTimeImmutable $completedAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Days the public link answers after sending (S9). The token is the only
     * credential of the portal, so it must not stay valid for ever; a
     * supplier who misses the window gets a new questionnaire.
     */
    public const int RESPONSE_WINDOW_DAYS = 90;

    public function isOpenForResponse(?DateTimeImmutable $now = null): bool
    {
        if ($this->status !== self::STATUS_SENT) {
            return false;
        }
        if (!$this->sentAt instanceof DateTimeImmutable) {
            return false;
        }

        return $this->sentAt->modify('+' . self::RESPONSE_WINDOW_DAYS . ' days') > ($now ?? new DateTimeImmutable());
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

    public function getSupplier(): ?Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(?Supplier $supplier): static
    {
        $this->supplier = $supplier;
        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    /**
     * Creates the link token and stores only its hash. The returned clear text is the
     * only copy: show it to the sender now (S37b, T18).
     */
    public function issuePublicToken(): string
    {
        $token = PublicLinkToken::issue();
        $this->publicToken = PublicLinkToken::hash($token);

        return $token;
    }

    /** Stores a hash no token has: the link no longer works (restore, revocation). */
    public function revokePublicToken(): static
    {
        $this->publicToken = PublicLinkToken::unusable();

        return $this;
    }

    public function matchesPublicToken(#[\SensitiveParameter] string $token): bool
    {
        return isset($this->publicToken) && PublicLinkToken::matches($this->publicToken, $token);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(string $status): static
    {
        $this->status = $status;
        return $this;
    }

    /**
     * @return list<array{id: string, text: string}>
     */
    public function getQuestions(): array
    {
        return $this->questions;
    }

    /**
     * @param list<array{id: string, text: string}> $questions
     */
    public function setQuestions(array $questions): static
    {
        $this->questions = $questions;
        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getAnswers(): array
    {
        return $this->answers;
    }

    /**
     * @param array<string, string> $answers
     */
    public function setAnswers(array $answers): static
    {
        $this->answers = $answers;
        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(?DateTimeImmutable $sentAt): static
    {
        $this->sentAt = $sentAt;
        return $this;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;
        return $this;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
