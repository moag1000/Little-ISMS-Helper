<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Document;
use App\Entity\PortfolioSnapshot;
use Doctrine\ORM\EntityManagerInterface;

/**
 * #[OnlyCalledFrom] fixture (G1a; the former Gate 85 type part B41 and NoDirectSetStatusRule, plus the Welle 11
 * mutations G10–G23). Every `expect:` line is a mutation the rule must report; the attribute sits on the real
 * entities (ComplianceRequirementFulfillment writers, setStatus() of every lifecycle entity).
 */
final class OnlyCalledFromWriters
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function fulfilment(ComplianceRequirementFulfillment $row, PortfolioSnapshot $snapshot): void
    {
        $row->setStatus('compliant'); // expect: gate85.secondWriter
        $row->setFulfillmentPercentage(100); // expect: gate85.secondWriter
        $row->clearOverride(); // expect: gate85.secondWriter
        $row->{'setStatus'}('compliant'); // expect: gate85.secondWriter
        $writer = [$row, 'setFulfillmentPercentage']; // expect: gate85.secondWriter
        $writer(50);
        $setter = 'setFulfillment' . 'Percentage'; // G12: the name in a local
        $row->{$setter}(100); // expect: gate85.secondWriter
        array_map([$row, 'setStatus'], ['x']); // expect: gate85.secondWriter
        $row->setFulfillmentNotes('read by people only');
        $snapshot->setFulfillmentPercentage(10);
    }

    /** G10/G11: the write as bulk DQL / SQL. */
    public function bulk(): void
    {
        $this->em->createQuery('UPDATE App\Entity\ComplianceRequirementFulfillment f SET f.fulfillmentPercentage = 100')->execute(); // expect: gate85.secondWriterBulkUpdate
        $this->em->getConnection()->executeStatement('UPDATE compliance_requirement_fulfillment SET status = 1'); // expect: gate85.secondWriterBulkUpdate
        $this->em->getConnection()->executeStatement('UPDATE compliance_requirement_fulfillment SET applicable = 1');
        $this->em->createQuery('UPDATE App\Entity\Document d SET d.status = :s')->execute(); // expect: lifecycle.directSetStatusBulkUpdate
        $this->em->createQueryBuilder()->update(Document::class, 'd')->set('d.status', ':s')->getQuery()->execute(); // expect: lifecycle.directSetStatusBulkUpdate
        $this->em->createQueryBuilder()->update(Document::class, 'd')->set('d.filename', ':s')->getQuery()->execute();
        $this->em->createQuery('SELECT d FROM App\Entity\Document d WHERE d.status = :s')->getResult();
    }

    /** NoDirectSetStatusRule's ground, and its Welle 11 mutations G17–G20. */
    public function lifecycleStatus(Document $doc, ?Document $maybe): void
    {
        $doc->setStatus('published'); // expect: lifecycle.directSetStatus
        $maybe?->setStatus('published'); // expect: lifecycle.directSetStatus
        $doc->{'setStatus'}('published'); // expect: lifecycle.directSetStatus
        call_user_func([$doc, 'setStatus'], 'published'); // expect: lifecycle.directSetStatus
        $cb = $doc->setStatus(...); // expect: lifecycle.directSetStatus
        $cb('x');
        call_user_func(Document::class . '::setStatus', 'x'); // expect: lifecycle.directSetStatus
        $doc->setOriginalFilename('fine.pdf');
    }

    public function reviewed(ComplianceRequirementFulfillment $row, Document $doc): void
    {
        // @fulfillment-writer-ok: fixture of a reviewed write
        $row->setStatus('compliant');
        $doc->setStatus('draft'); // @only-called-from-ok: fixture of a reviewed status write
    }

    /** G16/G21: an untyped receiver is not decidable (PHPStan level max: method.nonObject). */
    public function untyped(array $rows, mixed $doc): void
    {
        foreach ($rows as $row) {
            $row->setFulfillmentPercentage(100);
        }
        $doc->setStatus('published');
    }
}
