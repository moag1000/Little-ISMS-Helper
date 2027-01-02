<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\VersionedTrait;
use App\Enum\MenuDensity;
use App\Repository\UserRepository;
use App\Security\RoleNames;
use DateTimeImmutable;
use Deprecated;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use App\Attribute\ApiReadOnlyEvidence;
use App\Attribute\OnlyCalledFrom;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'user.validation.email_unique')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use VersionedTrait;

    // -------------------------------------------------------------------------
    // Holding-Rollen (Konzern-Strukturen)
    // -------------------------------------------------------------------------

    /**
     * Konzern-ISB / Group-CISO. Lese-quer-Kapazität über alle Tochter-Tenants.
     * Inherits ROLE_AUDITOR — kann ISMS-Dokumente und Risk-Register lesen,
     * aber keine Schreib-/Lösch-Operationen ausführen.
     * Einsatz: Board-Dashboards, Group-Reports, Portfolio-Übersicht.
     */
    public const ROLE_GROUP_CISO = 'ROLE_GROUP_CISO';

    /**
     * Read-Only auf alle Tochter-Tenants. Für externe oder interne Konzern-Auditoren,
     * die alle Subsidiaries prüfen müssen, ohne Schreibrechte zu haben.
     * Inherits ROLE_AUDITOR.
     * Einsatz: Konzerninterne Audits, Regulierungs-Reviews, Portfolio-Berichte.
     */
    public const ROLE_KONZERN_AUDITOR = 'ROLE_KONZERN_AUDITOR';

    // -------------------------------------------------------------------------

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string|null The hashed password (for local authentication)
     */
    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private ?string $lastName = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isActive = true;

    /** Last moment the account may sign in (e.g. an external auditor); null = no limit. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $accessExpiresAt = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isVerified = false;

    /** Not stored: set for the one flush of a login re-hash. */
    private bool $passwordHashUpgradeOnly = false;

    /** SHA-256 of the one-time link that sets a first or a new password; never the link itself. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $passwordLinkHash = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $passwordLinkExpiresAt = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $authProvider = null; // 'local', 'azure_oauth', 'azure_saml'

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $azureObjectId = null; // Azure AD Object ID

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $azureTenantId = null; // Azure AD Tenant ID

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $azureMetadata = null; // Additional Azure metadata

    /** Generic SSO: external subject claim (sub) — unique per provider, not globally. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $ssoExternalId = null;

    #[ORM\ManyToOne(targetEntity: IdentityProvider::class)]
    #[ORM\JoinColumn(name: 'sso_provider_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?IdentityProvider $ssoProvider = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastLoginAt = null;

    /** #1759: somebody else typed the password; the person must set their own before using anything else. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $passwordChangeRequired = false;

    /** #1758: set when the account gave itself the role Leitung as the only person of the organisation. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $topManagementSelfGrantedAt = null;

    /** #1758: the person confirmed that the split stays as it is after further accounts joined. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('confirmation of the split by the person (#1758)')]
    private ?DateTimeImmutable $topManagementSplitConfirmedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, Role>
     */
    #[ORM\ManyToMany(targetEntity: Role::class, inversedBy: 'users')]
    #[ORM\JoinTable(name: 'user_roles')]
    private Collection $customRoles;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $department = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $jobTitle = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $phoneNumber = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $profilePicture = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $language = 'de';

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $timezone = 'Europe/Berlin';

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $skipWelcomePage = false;

    /**
     * Guided Tour. Liste der Tour-IDs, die der User
     * durchlaufen hat (z. B. ['junior', 'cm']). Per ID, damit
     * Role-Umstieg eines Users alte Completions nicht aufräumt.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $completedTours = [];

    /**
     * Mapping-onboarding workflow progress (Laden->Reviewen->Mappen->Wiederverwenden).
     * Shape: { step:int, completed: list<string>, snapshot: {startedAt:string, mappingCount:int}, signals: {crossFrameworkSeen:bool} }
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $mappingOnboardingState = [];

    /**
     * previous QM-System background.
     *
     * Controls visibility of "Norm-Bridge" hints (ISO 27001 ↔ ISO 9001 etc.)
     * underneath form-labels. Set to 'iso_9001' for the ~80 % of customers
     * that join from an existing ISO-9001 QM-System; defaults to NULL =
     * never show bridges. Allowed values: 'iso_9001' | 'iso_14001' |
     * 'other' | 'none' | NULL.
     */
    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Choice(choices: ['iso_9001', 'iso_14001', 'other', 'none'])]
    private ?string $previousQmsBackground = null;

    // -------------------------------------------------------------------------
    // FairyAurora v4.0 — Alva Companion user preferences
    // -------------------------------------------------------------------------

    /**
     * Whether the Alva companion dock is shown to this user.
     * Default: true (visible by default to showcase v4.0 delight).
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $alvaCompanionEnabled = true;

    /**
     * Size of the Alva dock widget.
     * Allowed values: 'sm' | 'md' | 'lg'
     */
    #[ORM\Column(length: 8, options: ['default' => 'md'])]
    private string $alvaCompanionSize = 'md';

    /**
     * Corner position of the Alva dock on screen.
     * Allowed values: 'bottom-right' | 'bottom-left' | 'top-right' | 'top-left'
     */
    #[ORM\Column(length: 20, options: ['default' => 'bottom-right'])]
    private string $alvaCompanionPosition = 'bottom-right';

    /**
     * UI density preference for the mega-menu sidebar.
     */
    #[ORM\Column(type: 'string', length: 16, enumType: MenuDensity::class, options: ['default' => 'standard'])]
    private MenuDensity $menuDensity = MenuDensity::STANDARD;

    /**
     * ISO 27001 §7.2 Competence — structured per-user competency tracking.
     * JSON array: [{name, category: security|compliance|technical|leadership,
     *   level: 1-5, certifiedBy: string|null, certifiedAt: ISO-date|null, expiresAt: ISO-date|null}]
     *
     * @var array<int, array<string, mixed>>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $competencies = null;

    // -------------------------------------------------------------------------
    // Notification preferences
    // -------------------------------------------------------------------------

    #[ORM\Column(name: 'in_app_notifications_enabled')]
    private bool $inAppNotificationsEnabled = true;

    /** Daily reminder digest by mail; urgent statutory deadlines are always sent. */
    #[ORM\Column(name: 'reminder_digest_enabled', options: ['default' => true])]
    private bool $reminderDigestEnabled = true;

    #[ORM\Column(name: 'last_seen_notifications', nullable: true)]
    private ?DateTimeImmutable $lastSeenNotifications = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class, inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Tenant $tenant = null;

    /**
     * @var Collection<int, MfaToken>
     */
    #[ORM\OneToMany(targetEntity: MfaToken::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $mfaTokens;

    /**
     * Inverse side of {@see Person::$linkedUser}. Read-only convenience
     * accessor for the Person-Rollout (governance roles point to
     * Person, not User; we still want to surface "is this User backed
     * by a Person record?" cheaply). Lazy-loaded — Doctrine will only
     * issue a SELECT when {@see self::getLinkedPerson()} is called.
     *
     * Person.linkedUser is `ManyToOne` (no unique constraint) so we
     * model the inverse as a collection and treat the first row as the
     * canonical link. Business-rule = at most one Person per User; if
     * multiple rows show up, the first by id wins.
     *
     * @var Collection<int, Person>
     */
    #[ORM\OneToMany(targetEntity: Person::class, mappedBy: 'linkedUser')]
    private Collection $linkedPersons;

    public function __construct()
    {
        $this->customRoles = new ArrayCollection();
        $this->mfaTokens = new ArrayCollection();
        $this->linkedPersons = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        // Symfony requires a non-empty identifier; every stored user has an e-mail, only an unsaved one may not.
        return $this->email !== null && $this->email !== '' ? $this->email : 'user#' . ($this->id ?? 'new');
    }

    /**
     * Alias for getUserIdentifier() for backward compatibility
     */
    #[Deprecated(message: 'Use getUserIdentifier() instead')]
    public function getUsername(): string
    {
        return $this->getUserIdentifier();
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;

        // Add roles from custom role entities. Security hotfix: a custom role
        // may not impersonate a reserved Symfony role (e.g. a self-made
        // "ROLE_ALLOWED_TO_SWITCH") — see RoleNames::isGrantedByCustomRole().
        foreach ($this->customRoles as $customRole) {
            if (RoleNames::isGrantedByCustomRole($customRole->getName(), $customRole->isSystemRole())) {
                $roles[] = $customRole->getName();
            }
        }

        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_values(array_unique(array_filter($roles, 'is_string')));
    }

    /**
     * Get only the stored system roles (without automatic ROLE_USER and custom roles)
     * This is used for form pre-population
     *
     * @return list<string>
     */
    public function getStoredRoles(): array
    {
        return $this->roles;
    }

    /**
     * The role choice of the account: the stored roles, and ROLE_USER for an account that stores none
     * (accounts created by an external sign-in store none; effectively they are plain users). A deactivated account
     * (an erased one stores none, too) never counts as one. The permission
     * set of a system role follows this choice (SystemRoleSetListener, SystemRoleRepair).
     *
     * @return list<string>
     */
    public function getRoleChoice(): array
    {
        return $this->roles === [] && $this->isActive ? ['ROLE_USER'] : $this->roles;
    }

    /**
     * @param list<string> $roles
     */
    #[OnlyCalledFrom(
        callers: [
        \App\Security\UserAdministrationGuard::class,
        \App\Controller\UserManagementController::class,
        \App\Service\Sso\OidcAuthenticationFlow::class,
        \App\Service\Sso\SsoUserProvisioningService::class,
        \App\Service\User\UserErasure::class,
        \App\Command\SetupPermissionsCommand::class,
        \App\Command\GrantSuperAdminCommand::class,
        \App\Command\CreateScreenshotUserCommand::class,
    ],
        reason: 'the roles of an account change through the account administration (role ceiling, self-grant rule, audit) or a named operator path; a new caller is a new door: add it here with the reason after review',
    )]
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;
        // Whoever loses Leitung by any path ends the self-grant note (#1758).
        if (!in_array('ROLE_TOP_MGMT', $roles, true)) {
            $this->topManagementSelfGrantedAt = null;
            $this->topManagementSplitConfirmedAt = null;
        }

        return $this;
    }

    public function isPasswordChangeRequired(): bool
    {
        return $this->passwordChangeRequired;
    }

    /**
     * Call after storing a password that somebody other than the person typed (#1759): the person must change it
     * on the first sign-in. Accounts with an external sign-in have no local password to change.
     */
    public function requirePasswordChange(): static
    {
        if ($this->getSsoProvider() === null && $this->getSsoExternalId() === null && !$this->isAzureUser()) {
            $this->passwordChangeRequired = true;
        }

        return $this;
    }

    public function getTopManagementSelfGrantedAt(): ?DateTimeImmutable
    {
        return $this->topManagementSelfGrantedAt;
    }

    public function setTopManagementSelfGrantedAt(?DateTimeImmutable $at): static
    {
        $this->topManagementSelfGrantedAt = $at;
        $this->topManagementSplitConfirmedAt = null;

        return $this;
    }

    public function getTopManagementSplitConfirmedAt(): ?DateTimeImmutable
    {
        return $this->topManagementSplitConfirmedAt;
    }

    public function setTopManagementSplitConfirmedAt(?DateTimeImmutable $at): static
    {
        $this->topManagementSplitConfirmedAt = $at;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    /**
     * The same password in a stronger hash (login re-hash): no new password, so nothing that hangs on "the
     * password changed" (API tokens, see RevokeApiTokensOnDeactivationListener) reacts.
     */
    public function upgradePasswordHash(string $hash): static
    {
        $this->password = $hash;
        $this->passwordHashUpgradeOnly = true;

        return $this;
    }

    public function consumePasswordHashUpgradeMark(): bool
    {
        $was = $this->passwordHashUpgradeOnly;
        $this->passwordHashUpgradeOnly = false;

        return $was;
    }

    public function setPassword(?string $password): static
    {
        $this->passwordHashUpgradeOnly = false;
        $this->password = $password;
        // Any new password (profile, administrator, import, restore) ends an open invitation or reset link.
        $this->passwordLinkHash = null;
        $this->passwordLinkExpiresAt = null;
        // A new password replaces a temporary one; whoever typed it for another person says so with requirePasswordChange().
        $this->passwordChangeRequired = false;

        return $this;
    }

    /**
     * @see UserInterface
     */
    #[\Deprecated(message: 'No transient credentials stored on User; method kept for BC only.', since: 'symfony/security-http 7.3')]
    public function eraseCredentials(): void
    {
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;
        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;
        return $this;
    }

    public function getFullName(): string
    {
        return $this->firstName . ' ' . $this->lastName;
    }

    /**
     * A user printed where text is expected (a template, a form label, a message parameter) shows the name.
     * Without this every forgotten `.fullName` ends in "Object of class User could not be converted to string".
     */
    public function __toString(): string
    {
        $name = trim($this->getFullName());

        return $name !== '' ? $name : (string) $this->email;
    }

    /**
     * Read-only accessor for the canonical {@see Person} record linked
     * to this User. Returns null when no Person profile exists yet.
     *
     * Used by Person-Rollout consumers (Asset/Risk/Control/Document
     * owner-pickers, Policy-Wizard role validators) to decide whether
     * a legacy User-id can be resolved to a Person without an
     * additional repository call.
     */
    public function getLinkedPerson(): ?Person
    {
        if ($this->linkedPersons->isEmpty()) {
            return null;
        }

        return $this->linkedPersons->first() ?: null;
    }

    /**
     * @return Collection<int, Person>
     */
    public function getLinkedPersons(): Collection
    {
        return $this->linkedPersons;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    #[OnlyCalledFrom(
        callers: [
        \App\Controller\UserManagementController::class,
        \App\Service\User\UserBulkActionService::class,
        \App\Service\User\UserCsvImporter::class,
        \App\Service\User\UserErasure::class,
        \App\Service\Sso\OidcAuthenticationFlow::class,
        \App\Service\Sso\SsoUserProvisioningService::class,
        \App\Command\SetupPermissionsCommand::class,
        \App\Command\CreateScreenshotUserCommand::class,
    ],
        reason: 'an account is switched on or off through the account administration, the bulk action, the import, the erasure or a sign-in provisioning path; a new caller is a new door: add it here with the reason after review',
    )]
    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        if (!$isActive) {
            $this->passwordLinkHash = null;
            $this->passwordLinkExpiresAt = null;
        }

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;
        return $this;
    }

    public function getAuthProvider(): ?string
    {
        return $this->authProvider;
    }

    public function setAuthProvider(?string $authProvider): static
    {
        $this->authProvider = $authProvider;
        return $this;
    }

    public function getAzureObjectId(): ?string
    {
        return $this->azureObjectId;
    }

    public function setAzureObjectId(?string $azureObjectId): static
    {
        $this->azureObjectId = $azureObjectId;
        return $this;
    }

    public function getAzureTenantId(): ?string
    {
        return $this->azureTenantId;
    }

    public function setAzureTenantId(?string $azureTenantId): static
    {
        $this->azureTenantId = $azureTenantId;
        return $this;
    }

    public function getAzureMetadata(): ?array
    {
        return $this->azureMetadata;
    }

    public function setAzureMetadata(?array $azureMetadata): static
    {
        $this->azureMetadata = $azureMetadata;
        return $this;
    }

    public function getSsoExternalId(): ?string
    {
        return $this->ssoExternalId;
    }

    public function setSsoExternalId(?string $id): static
    {
        $this->ssoExternalId = $id;
        return $this;
    }

    public function getPasswordLinkHash(): ?string
    {
        return $this->passwordLinkHash;
    }

    public function getPasswordLinkExpiresAt(): ?DateTimeImmutable
    {
        return $this->passwordLinkExpiresAt;
    }

    public function setPasswordLink(?string $hash, ?DateTimeImmutable $expiresAt): static
    {
        $this->passwordLinkHash = $hash;
        $this->passwordLinkExpiresAt = $expiresAt;

        return $this;
    }

    public function getSsoProvider(): ?IdentityProvider
    {
        return $this->ssoProvider;
    }

    public function setSsoProvider(?IdentityProvider $provider): static
    {
        $this->ssoProvider = $provider;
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

    public function getAccessExpiresAt(): ?DateTimeImmutable
    {
        return $this->accessExpiresAt;
    }

    public function setAccessExpiresAt(?DateTimeImmutable $accessExpiresAt): static
    {
        $this->accessExpiresAt = $accessExpiresAt;
        return $this;
    }

    /** True once the time limit is over; the one place that compares it (UserChecker refuses on it). */
    public function hasAccessExpired(?DateTimeImmutable $now = null): bool
    {
        return $this->accessExpiresAt !== null && $this->accessExpiresAt <= ($now ?? new DateTimeImmutable());
    }

    public function getLastLoginAt(): ?DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?DateTimeImmutable $lastLoginAt): static
    {
        $this->lastLoginAt = $lastLoginAt;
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

    /**
     * @return Collection<int, Role>
     */
    public function getCustomRoles(): Collection
    {
        return $this->customRoles;
    }

    public function addCustomRole(Role $customRole): static
    {
        if (!$this->customRoles->contains($customRole)) {
            $this->customRoles->add($customRole);
        }

        return $this;
    }

    public function removeCustomRole(Role $customRole): static
    {
        $this->customRoles->removeElement($customRole);
        return $this;
    }

    public function getDepartment(): ?string
    {
        return $this->department;
    }

    public function setDepartment(?string $department): static
    {
        $this->department = $department;
        return $this;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): static
    {
        $this->jobTitle = $jobTitle;
        return $this;
    }

    public function getPhoneNumber(): ?string
    {
        return $this->phoneNumber;
    }

    public function setPhoneNumber(?string $phoneNumber): static
    {
        $this->phoneNumber = $phoneNumber;
        return $this;
    }

    public function getProfilePicture(): ?string
    {
        return $this->profilePicture;
    }

    public function setProfilePicture(?string $profilePicture): static
    {
        $this->profilePicture = $profilePicture;
        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): static
    {
        $this->language = $language;
        return $this;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): static
    {
        $this->timezone = $timezone;
        return $this;
    }

    public function isSkipWelcomePage(): bool
    {
        return $this->skipWelcomePage;
    }

    public function setSkipWelcomePage(bool $skipWelcomePage): static
    {
        $this->skipWelcomePage = $skipWelcomePage;
        return $this;
    }

    /** @return list<string> */
    public function getCompletedTours(): array
    {
        return $this->completedTours;
    }

    public function hasCompletedTour(string $tourId): bool
    {
        return in_array($tourId, $this->completedTours, true);
    }

    public function markTourCompleted(string $tourId): static
    {
        if (!$this->hasCompletedTour($tourId)) {
            $this->completedTours[] = $tourId;
        }
        return $this;
    }

    /** Completed, or "do not ask again" on the banner ({@see \App\Controller\ProfileController::dismissBanner()}): no more offer. */
    public function isTourSettled(string $tourId): bool
    {
        return $this->hasCompletedTour($tourId)
            || isset($this->mappingOnboardingState['dismissed_banners']['tour_' . $tourId]);
    }

    /** The banner comes back, so a dismissal goes with the completion. */
    public function resetTour(string $tourId): static
    {
        unset($this->mappingOnboardingState['dismissed_banners']['tour_' . $tourId]);
        $this->completedTours = array_values(array_filter(
            $this->completedTours,
            static fn (string $t): bool => $t !== $tourId,
        ));
        return $this;
    }

    public function resetAllTours(): static
    {
        $this->completedTours = [];
        foreach (array_keys($this->mappingOnboardingState['dismissed_banners'] ?? []) as $key) {
            if (str_starts_with((string) $key, 'tour_')) {
                unset($this->mappingOnboardingState['dismissed_banners'][$key]);
            }
        }
        return $this;
    }

    /** @return array<string, mixed> */
    public function getMappingOnboardingState(): array
    {
        return $this->mappingOnboardingState;
    }

    /** @param array<string, mixed> $state */
    public function setMappingOnboardingState(array $state): static
    {
        $this->mappingOnboardingState = $state;

        return $this;
    }

    /**
     * read previous QM-System background.
     *
     * @return string|null One of 'iso_9001' | 'iso_14001' | 'other' | 'none' | NULL.
     */
    public function getPreviousQmsBackground(): ?string
    {
        return $this->previousQmsBackground;
    }

    public function setPreviousQmsBackground(?string $previousQmsBackground): static
    {
        $allowed = ['iso_9001', 'iso_14001', 'other', 'none', null];
        if (!in_array($previousQmsBackground, $allowed, true)) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(\sprintf(
                'Invalid previousQmsBackground "%s". Allowed: iso_9001, iso_14001, other, none, null.',
                $previousQmsBackground,
            ));
        }
        $this->previousQmsBackground = $previousQmsBackground;
        return $this;
    }

    /**
     * Check if user has a specific permission
     */
    public function hasPermission(string $permission): bool
    {
        foreach ($this->customRoles as $customRole) {
            if ($customRole->hasPermission($permission)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if user is authenticated via Azure
     */
    public function isAzureUser(): bool
    {
        return in_array($this->authProvider, ['azure_oauth', 'azure_saml']);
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

    /**
     * @return Collection<int, MfaToken>
     */
    public function getMfaTokens(): Collection
    {
        return $this->mfaTokens;
    }

    /**
     * Whether the user has at least one active MFA token, i.e. a second factor
     * is enrolled. Mirrors MfaService::userHasMfaEnabled() but on the entity so
     * request-time enforcement does not need the (final) service.
     */
    public function hasActiveMfaToken(): bool
    {
        foreach ($this->mfaTokens as $token) {
            if ($token->isActive()) {
                return true;
            }
        }

        return false;
    }

    public function addMfaToken(MfaToken $mfaToken): static
    {
        if (!$this->mfaTokens->contains($mfaToken)) {
            $this->mfaTokens->add($mfaToken);
            $mfaToken->setUser($this);
        }

        return $this;
    }

    public function removeMfaToken(MfaToken $mfaToken): static
    {
        // set the owning side to null (unless already changed)
        if ($this->mfaTokens->removeElement($mfaToken) && $mfaToken->getUser() === $this) {
            $mfaToken->setUser(null);
        }

        return $this;
    }

    /**
     * Part of the remember-me cookie signature (security.yaml `signature_properties`): the ids of
     * the active second factors. A cookie issued before an enrolment, a removal or a new device no
     * longer opens a session — a remember-me login counts as both factors only because of this.
     */
    public function getMfaRememberMeMarker(): string
    {
        $ids = [];
        foreach ($this->mfaTokens as $token) {
            if ($token->isActive()) {
                $ids[] = (int) $token->getId();
            }
        }
        sort($ids);

        return implode(',', $ids);
    }

    /**
     * Check if user has any active MFA tokens
     */
    public function hasMfaEnabled(): bool
    {
        foreach ($this->mfaTokens as $token) {
            if ($token->isActive()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get count of active MFA tokens
     */
    public function getActiveMfaTokenCount(): int
    {
        $count = 0;
        foreach ($this->mfaTokens as $token) {
            if ($token->isActive()) {
                $count++;
            }
        }
        return $count;
    }

    // -------------------------------------------------------------------------
    // FairyAurora v4.0 — Alva Companion getters / setters
    // -------------------------------------------------------------------------

    public function isAlvaCompanionEnabled(): bool
    {
        return $this->alvaCompanionEnabled;
    }

    /** Alias for Twig (app.user.alvaCompanionEnabled) */
    public function getAlvaCompanionEnabled(): bool
    {
        return $this->alvaCompanionEnabled;
    }

    public function setAlvaCompanionEnabled(bool $alvaCompanionEnabled): static
    {
        $this->alvaCompanionEnabled = $alvaCompanionEnabled;
        return $this;
    }

    public function getAlvaCompanionSize(): string
    {
        return $this->alvaCompanionSize;
    }

    public function setAlvaCompanionSize(string $alvaCompanionSize): static
    {
        $this->alvaCompanionSize = $alvaCompanionSize;
        return $this;
    }

    public function getAlvaCompanionPosition(): string
    {
        return $this->alvaCompanionPosition;
    }

    public function setAlvaCompanionPosition(string $alvaCompanionPosition): static
    {
        $this->alvaCompanionPosition = $alvaCompanionPosition;
        return $this;
    }

    public function getMenuDensity(): MenuDensity
    {
        return $this->menuDensity;
    }

    public function setMenuDensity(MenuDensity $density): static
    {
        $this->menuDensity = $density;
        return $this;
    }

    /** @return array<int, array<string, mixed>>|null */
    public function getCompetencies(): ?array
    {
        return $this->competencies;
    }

    /** @param array<int, array<string, mixed>>|null $competencies */
    public function setCompetencies(?array $competencies): static
    {
        $this->competencies = $competencies;
        return $this;
    }

    // -------------------------------------------------------------------------
    // Notification preferences
    // -------------------------------------------------------------------------

    public function isInAppNotificationsEnabled(): bool
    {
        return $this->inAppNotificationsEnabled;
    }

    public function setInAppNotificationsEnabled(bool $inAppNotificationsEnabled): static
    {
        $this->inAppNotificationsEnabled = $inAppNotificationsEnabled;
        return $this;
    }

    public function isReminderDigestEnabled(): bool
    {
        return $this->reminderDigestEnabled;
    }

    public function setReminderDigestEnabled(bool $enabled): static
    {
        $this->reminderDigestEnabled = $enabled;
        return $this;
    }

    public function getLastSeenNotifications(): ?DateTimeImmutable
    {
        return $this->lastSeenNotifications;
    }

    public function setLastSeenNotifications(?DateTimeImmutable $lastSeenNotifications): static
    {
        $this->lastSeenNotifications = $lastSeenNotifications;
        return $this;
    }
}
