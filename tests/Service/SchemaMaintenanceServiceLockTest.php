<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AuditLogger;
use App\Service\SchemaHealthService;
use App\Service\SchemaMaintenanceService;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SchemaMaintenanceServiceLockTest extends TestCase
{
    private function makeServiceWithConnection(\Doctrine\DBAL\Connection $conn): SchemaMaintenanceService
    {
        $df = $this->createMock(DependencyFactory::class);
        $df->method('getConnection')->willReturn($conn);
        return new SchemaMaintenanceService(
            $this->createMock(SchemaHealthService::class),
            $df,
            $this->createMock(AuditLogger::class),
            $this->createMock(ManagerRegistry::class),
        );
    }

    #[Test]
    public function withSchemaLockReturnsBlockedWhenLockBusy(): void
    {
        $conn = $this->createMock(\Doctrine\DBAL\Connection::class);
        $conn->method('fetchOne')->willReturn(0); // GET_LOCK busy

        $service = $this->makeServiceWithConnection($conn);
        $ref = new \ReflectionMethod($service, 'withSchemaLock');
        $locked = ['success' => false, 'blocked' => 'locked', 'error' => 'Another schema operation is in progress.'];
        $result = $ref->invoke($service, fn () => ['success' => true], $locked);

        self::assertSame($locked, $result);
    }

    #[Test]
    public function withSchemaLockRunsAndReleasesWhenFree(): void
    {
        $conn = $this->createMock(\Doctrine\DBAL\Connection::class);
        $released = false;
        // An unread SELECT result from executeStatement() would block every later query on MySQL.
        $conn->expects(self::never())->method('executeStatement');
        $conn->method('fetchOne')->willReturnCallback(static function (string $sql) use (&$released): int {
            $released = $released || str_contains($sql, 'RELEASE_LOCK');

            return 1;
        });

        $service = $this->makeServiceWithConnection($conn);
        $ref = new \ReflectionMethod($service, 'withSchemaLock');
        $result = $ref->invoke($service, fn () => ['success' => true, 'executed' => 3], ['success' => false]);

        self::assertSame(['success' => true, 'executed' => 3], $result);
        self::assertTrue($released);
    }

    #[Test]
    public function reconcileSchemaReturnsCompleteShapeWhenLockBusy(): void
    {
        $conn = $this->createMock(\Doctrine\DBAL\Connection::class);
        $conn->method('fetchOne')->willReturn(0);

        $result = $this->makeServiceWithConnection($conn)->reconcileSchema('system', false);

        self::assertFalse($result['success']);
        self::assertSame('locked', $result['blocked']);
        self::assertSame(0, $result['executed']);
        self::assertSame([], $result['auto_marked']);
    }
}
