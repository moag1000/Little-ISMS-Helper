<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Document;
use App\Entity\DocumentSection;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DocumentSection>
 *
 * @method DocumentSection|null find($id, $lockMode = null, $lockVersion = null)
 * @method DocumentSection|null findOneBy(array $criteria, array $orderBy = null)
 * @method DocumentSection[]    findAll()
 * @method DocumentSection[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DocumentSectionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DocumentSection::class);
    }

    /**
     * All sections for a host document, ordered by sectionKey for stable
     * UI display.
     *
     * @return DocumentSection[]
     */
    public function findByDocument(Document $document): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.document = :doc')
            ->setParameter('doc', $document)
            ->orderBy('s.sectionKey', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOneByDocumentAndKey(Document $document, string $sectionKey): ?DocumentSection
    {
        return $this->findOneBy(['document' => $document, 'sectionKey' => $sectionKey]);
    }
}
