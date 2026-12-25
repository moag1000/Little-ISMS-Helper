<?php

declare(strict_types=1);

namespace App\Service\Privacy;

use App\Entity\Person;
use App\Entity\PhysicalAccessLog;
use App\Entity\Tenant;
use App\Repository\PersonRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * GDPR Art. 17 for people who have no account: a Person record (visitor,
 * contractor, staff without login). Like {@see \App\Service\User\UserErasure}
 * this anonymises and never deletes: the access log keeps time, door and type
 * (security evidence, ISO 27001 7.2/7.4), but loses name, badge, company and
 * free text. A Person linked to an account is skipped — the account's own
 * erasure unlinks and anonymises it.
 *
 * One `person_erased` audit row per record, with a hash of the old address.
 */
final readonly class PersonErasure
{
    public const string ANONYMOUS_NAME = 'Anonymisiert';

    /** Upper bound of records one request can touch. */
    private const int MAX_RECORDS = 50;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PersonRepository $personRepository,
        private AuditLogger $auditLogger,
    ) {
    }

    /**
     * Anonymises the persons of this organisation that carry the given e-mail.
     *
     * @return array{erased: int, skipped_linked: int}
     */
    public function eraseByEmail(Tenant $tenant, string $email): array
    {
        $email = trim($email);
        if ($email === '') {
            return ['erased' => 0, 'skipped_linked' => 0];
        }

        $erased = 0;
        $skipped = 0;
        foreach ($this->personRepository->findBy(['email' => $email, 'tenant' => $tenant], null, self::MAX_RECORDS) as $person) {
            if ($person->getLinkedUser() !== null) {
                ++$skipped;
                continue;
            }
            $this->anonymise($person, $email);
            ++$erased;
        }
        $this->entityManager->flush();

        return ['erased' => $erased, 'skipped_linked' => $skipped];
    }

    private function anonymise(Person $person, string $email): void
    {
        $id = $person->getId();
        $person->setFullName(self::ANONYMOUS_NAME . ' #' . $id)
            ->setEmail(null)
            ->setPhone(null)
            ->setCompany(null)
            ->setDepartment(null)
            ->setJobTitle(null)
            ->setBadgeId(null)
            ->setNotes(null)
            ->setActive(false);
        foreach ($person->getAccessLogs() as $log) {
            /** @var PhysicalAccessLog $log */
            $log->setPersonName(self::ANONYMOUS_NAME)
                ->setBadgeId(null)
                ->setCompany(null)
                ->setEscortedBy(null)
                ->setNotes(null);
        }

        $this->auditLogger->logCustom(
            'person_erased',
            'Person',
            $id,
            ['email_sha256' => hash('sha256', mb_strtolower($email))],
            ['anonymised' => true],
            sprintf('Person #%d anonymised (GDPR Art. 17)', (int) $id),
        );
    }
}
