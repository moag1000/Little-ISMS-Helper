<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Entity\IsmsRegisterEntry;
use App\Entity\Tenant;
use App\Enum\RegisterType;
use App\Repository\IsmsRegisterEntryRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\PreloadsPeople;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use DateTimeInterface;

/**
 * Crypto objects that still use only classical public-key methods (RSA, elliptic curves, Diffie-Hellman, DSA):
 * the date is the BSI benchmark for the end of their sole use ({@see CryptoMigrationAssessor}). The duty ends when
 * the entry names a hybrid or quantum-safe method, or is archived. Owner and deputies act; without an owner the CISO.
 */
final class CryptoMigrationSource implements DeadlineSource, PreloadsPeople
{
    public function __construct(
        private readonly IsmsRegisterEntryRepository $entries,
        private readonly CryptoMigrationAssessor $assessor,
    ) {
    }

    public function slug(): string
    {
        return 'crypto_migration';
    }

    public function label(): string
    {
        return 'Umstellung auf quantensichere Verfahren';
    }

    public function requiredModule(): ?string
    {
        return null;
    }

    /** @return iterable<IsmsRegisterEntry> */
    public function findOpen(Tenant $tenant): iterable
    {
        foreach ($this->entries->findByType($tenant, RegisterType::CRYPTO_OBJECT) as $entry) {
            if ($this->assessor->assess($entry)->needsMigration()) {
                yield $entry;
            }
        }
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof IsmsRegisterEntry);

        return $this->assessor->assess($item)->deadline;
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof IsmsRegisterEntry);

        return sprintf('%s (%s)', (string) $item->getTitle(), (string) $item->getReference());
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof IsmsRegisterEntry);

        return $item->isArchived() || !$this->assessor->assess($item)->needsMigration();
    }

    public function refId(object $item): int
    {
        assert($item instanceof IsmsRegisterEntry);

        return (int) $item->getId();
    }

    public function supports(object $item): bool
    {
        return $item instanceof IsmsRegisterEntry && $item->getType() === RegisterType::CRYPTO_OBJECT;
    }

    /** @return list<string> */
    public function peopleCollections(): array
    {
        return ['deputyPersons'];
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof IsmsRegisterEntry);

        return Responsibility::holders($item->getOwnerUser(), $item->getOwnerPerson())
            ->withDeputies(...$item->getDeputyPersons()->toArray())
            ->orRoles('ROLE_CISO', 'ROLE_ISB');
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof IsmsRegisterEntry);

        return new RecordLink('app_register_entry_show', ['id' => (int) $item->getId()]);
    }

    /** Two years of lead: a migration takes long (TR-02102-1 2.1), but the 2030 and 2031 dates must not crowd My Day today. */
    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'crypto_migration', leadDays: 730, normReference: 'BSI TR-02102-1 · BSI-Leitlinie PQC 2026');
    }
}
