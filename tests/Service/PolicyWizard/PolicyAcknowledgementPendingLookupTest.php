<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\PolicyAcknowledgement;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\PolicyAcknowledgementRepository;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\PolicyWizard\PolicyAcknowledgementService;
use App\Service\PolicyWizard\PolicyAudienceResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S50: My Day and the inbox ask on every page load which policies wait for the person. Every approved policy cost an
 * audience load (all active users) plus a row lookup, so a freshly approved policy made every page dearer and the
 * cost grew with the number of policies. The person's rows come in one query; a row (pending: the campaign's snapshot
 * of the audience, acknowledged: done) settles the question without the audience.
 */
#[AllowMockObjectsWithoutExpectations]
final class PolicyAcknowledgementPendingLookupTest extends TestCase
{
    #[Test]
    public function rowsSettleTheQuestionWithoutLoadingTheAudience(): void
    {
        $tenant = new Tenant();
        $user = $this->user($tenant, 7);
        $pendingDoc = $this->document($tenant, 11);
        $doneDoc = $this->document($tenant, 12);
        $lateDoc = $this->document($tenant, 13); // no row: the audience decides, the person is not in it

        $users = $this->createMock(UserRepository::class);
        // Only the document without a row resolves the audience (strategy 3: every active user).
        $users->expects(self::once())->method('findActiveUsers')->willReturn([]);

        $acks = $this->createMock(PolicyAcknowledgementRepository::class);
        $version = PolicyAcknowledgementService::versionOf($pendingDoc);
        $acks->expects(self::once())->method('statusByKeyFor')->willReturn([
            '11|' . $version => PolicyAcknowledgement::STATUS_PENDING,
            '12|' . $version => PolicyAcknowledgement::STATUS_ACKNOWLEDGED,
        ]);
        $acks->expects(self::never())->method('findOneFor');

        $service = $this->service([$pendingDoc, $doneDoc, $lateDoc], $acks, $users);

        self::assertSame([$pendingDoc], $service->pendingDocumentsForUser($user));
    }

    /** @param list<Document> $documents */
    private function service(array $documents, PolicyAcknowledgementRepository $acks, UserRepository $users): PolicyAcknowledgementService
    {
        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn($documents);
        $qb = $this->createStub(QueryBuilder::class);
        foreach (['where', 'andWhere', 'setParameter'] as $method) {
            $qb->method($method)->willReturnSelf();
        }
        $qb->method('getQuery')->willReturn($query);
        $docRepo = $this->createStub(EntityRepository::class);
        $docRepo->method('createQueryBuilder')->willReturn($qb);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($docRepo);

        return new PolicyAcknowledgementService($em, $acks, new PolicyAudienceResolver($users), $this->createStub(AuditLogger::class));
    }

    private function user(Tenant $tenant, int $id): User
    {
        $user = (new User())->setTenant($tenant);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private function document(Tenant $tenant, int $id): Document
    {
        $document = (new Document())->setTenant($tenant)->setRequiresAcknowledgement(true);
        (new \ReflectionProperty(Document::class, 'id'))->setValue($document, $id);

        return $document;
    }
}
