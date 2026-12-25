<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Document;
use App\Entity\PolicyAcknowledgement;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PolicyAcknowledgement>
 *
 * @method PolicyAcknowledgement|null find($id, $lockMode = null, $lockVersion = null)
 * @method PolicyAcknowledgement|null findOneBy(array $criteria, array $orderBy = null)
 * @method PolicyAcknowledgement[]    findAll()
 * @method PolicyAcknowledgement[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class PolicyAcknowledgementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PolicyAcknowledgement::class);
    }

    public function findOneFor(Tenant $tenant, Document $document, User $user, string $documentVersion): ?PolicyAcknowledgement
    {
        return $this->findOneBy([
            'tenant' => $tenant,
            'document' => $document,
            'user' => $user,
            'documentVersion' => $documentVersion,
        ]);
    }

    /**
     * The user's ACKNOWLEDGED rows of the tenant as "documentId|version" keys — one query
     * for a whole list of documents instead of {@see findOneFor()} per document (S31).
     *
     * @return array<string, true>
     */
    public function acknowledgedKeysFor(Tenant $tenant, User $user): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.document) AS documentId', 'a.documentVersion AS version')
            ->andWhere('a.tenant = :tenant')
            ->andWhere('a.user = :user')
            ->andWhere('a.status = :status')
            ->setParameter('tenant', $tenant)
            ->setParameter('user', $user)
            ->setParameter('status', PolicyAcknowledgement::STATUS_ACKNOWLEDGED)
            ->getQuery()
            ->getScalarResult();
        $keys = [];
        foreach ($rows as $row) {
            $keys[$row['documentId'] . '|' . $row['version']] = true;
        }

        return $keys;
    }

    /**
     * The user's rows of the tenant (pending and acknowledged) as "documentId|version" => status — one query for a
     * whole list of documents (what My Day and the inbox ask on every page load).
     *
     * @return array<string, string>
     */
    public function statusByKeyFor(Tenant $tenant, User $user): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.document) AS documentId', 'a.documentVersion AS version', 'a.status AS status')
            ->andWhere('a.tenant = :tenant')
            ->andWhere('a.user = :user')
            ->setParameter('tenant', $tenant)
            ->setParameter('user', $user)
            ->getQuery()
            ->getScalarResult();
        $statuses = [];
        foreach ($rows as $row) {
            $key = $row['documentId'] . '|' . $row['version'];
            // An acknowledged row wins over a pending one of the same version.
            if (($statuses[$key] ?? null) !== PolicyAcknowledgement::STATUS_ACKNOWLEDGED) {
                $statuses[$key] = (string) $row['status'];
            }
        }

        return $statuses;
    }

    /**
     * @return PolicyAcknowledgement[]
     *
     * Returns only completed ACKNOWLEDGED rows for
     * coverage-style queries. Pending campaign rows are tracked
     * separately via {@see findPendingByDocument()}.
     */
    public function findByDocument(Document $document): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.document = :document')
            ->andWhere('a.status = :status')
            ->setParameter('document', $document)
            ->setParameter('status', PolicyAcknowledgement::STATUS_ACKNOWLEDGED)
            ->orderBy('a.acknowledgedAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return PolicyAcknowledgement[]
     */
    public function findPendingByDocument(Document $document): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.document = :document')
            ->andWhere('a.status = :status')
            ->setParameter('document', $document)
            ->setParameter('status', PolicyAcknowledgement::STATUS_PENDING)
            ->orderBy('a.requestedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Ids of documents that still carry pending requests (nightly sweep, all organisations).
     *
     * @return list<int>
     */
    public function findDocumentIdsWithPendingRows(): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('DISTINCT IDENTITY(a.document) AS documentId')
            ->where('a.status = :status')
            ->setParameter('status', PolicyAcknowledgement::STATUS_PENDING)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $r): int => (int) $r['documentId'], $rows));
    }
}
