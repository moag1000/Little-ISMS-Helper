<?php

declare(strict_types=1);

namespace App\Tests\Stub;

use App\Entity\Document;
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
use PHPUnit\Framework\TestCase;

/**
 * A real {@see PolicyAcknowledgementService} (final) over fixed documents and users, for tests
 * of the code that asks it which policies wait for a person (My Day, inbox).
 */
final class PolicyAckServiceFactory
{
    /**
     * @param list<Document> $documents what the tenant query returns
     * @param list<User> $activeUsers the active users the audience is drawn from
     */
    public static function create(TestCase $test, array $documents = [], array $activeUsers = []): PolicyAcknowledgementService
    {
        $make = static fn (string $class) => (new \ReflectionMethod($test, 'createStub'))->invoke($test, $class);

        $query = $make(Query::class);
        $query->method('getResult')->willReturn($documents);
        $qb = $make(QueryBuilder::class);
        foreach (['where', 'andWhere', 'setParameter'] as $m) {
            $qb->method($m)->willReturnSelf();
        }
        $qb->method('getQuery')->willReturn($query);
        $docRepo = $make(EntityRepository::class);
        $docRepo->method('createQueryBuilder')->willReturn($qb);
        $em = $make(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($docRepo);

        $users = $make(UserRepository::class);
        $users->method('findActiveUsers')->willReturn($activeUsers);
        $acks = $make(PolicyAcknowledgementRepository::class);
        $acks->method('findOneFor')->willReturn(null);

        return new PolicyAcknowledgementService($em, $acks, new PolicyAudienceResolver($users), $make(AuditLogger::class));
    }
}
