<?php

declare(strict_types=1);

namespace App\Tests\Service\ComplianceWizard\Check\PolicyWizard;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Repository\DocumentRepository;
use App\Service\ComplianceWizard\Check\PolicyWizard\PolicyApprovalChainCompletedCheck;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class PolicyApprovalChainCompletedCheckTest extends TestCase
{
    private DocumentRepository&MockObject $documentRepository;
    private PolicyApprovalChainCompletedCheck $check;

    protected function setUp(): void
    {
        $this->documentRepository = $this->createMock(DocumentRepository::class);
        $this->check = new PolicyApprovalChainCompletedCheck($this->documentRepository);
    }

    #[Test]
    public function scoresZeroWhenNoPoliciesYet(): void
    {
        $this->documentRepository->method('createQueryBuilder')->willReturn($this->stubResultQueryBuilder([]));

        $result = $this->check->run($this->createMock(Tenant::class));

        self::assertFalse($result->passed);
        self::assertSame(0.0, $result->score);
        self::assertSame('no_data', $result->details['reason']);
        self::assertNotNull($result->gap);
    }

    #[Test]
    public function passesWhenEveryPolicyIsApprovedOrPublished(): void
    {
        $this->documentRepository->method('createQueryBuilder')->willReturn($this->stubResultQueryBuilder([
            $this->policy(1, 'approved'),
            $this->policy(2, 'published'),
        ]));

        $result = $this->check->run($this->createMock(Tenant::class));

        self::assertTrue($result->passed);
        self::assertSame(100.0, $result->score);
        self::assertSame(2, $result->details['policies_signed']);
        self::assertNull($result->gap);
    }

    #[Test]
    public function aDraftAndAPolicyInReviewCountAgainstTheScore(): void
    {
        $this->documentRepository->method('createQueryBuilder')->willReturn($this->stubResultQueryBuilder([
            $this->policy(1, 'published'),
            $this->policy(2, 'draft'),
            $this->policy(3, 'in_review'),
            $this->policy(4, 'approved'),
        ]));

        $result = $this->check->run($this->createMock(Tenant::class));

        self::assertFalse($result->passed);
        self::assertSame(50.0, $result->score);
        self::assertSame(2, $result->details['policies_unsigned']);
        self::assertSame('critical', $result->gap['priority']);
        self::assertSame([2, 3], array_column($result->gap['items'], 'document_id'));
    }

    private function policy(int $id, string $status): Document
    {
        $policy = $this->createMock(Document::class);
        $policy->method('getId')->willReturn($id);
        $policy->method('getStatus')->willReturn($status);
        $policy->method('getOriginalFilename')->willReturn('policy-' . $id . '.pdf');

        return $policy;
    }

    /**
     * @param list<object> $documents
     */
    private function stubResultQueryBuilder(array $documents): QueryBuilder&MockObject
    {
        $query = $this->getMockBuilder(Query::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getResult'])
            ->getMock();
        $query->method('getResult')->willReturn($documents);

        $qb = $this->createMock(QueryBuilder::class);
        foreach (['select', 'innerJoin', 'where', 'andWhere', 'setParameter'] as $method) {
            $qb->method($method)->willReturnSelf();
        }
        $qb->method('getQuery')->willReturn($query);

        return $qb;
    }
}
