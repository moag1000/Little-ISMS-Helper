<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Exception\Io\IoException;
use App\Util\PdoQuery;
use PHPUnit\Framework\TestCase;

final class PdoQueryTest extends TestCase
{
    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is not available.');
        }
    }

    private function silentPdo(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);

        return $pdo;
    }

    public function testAValidQueryReturnsTheStatement(): void
    {
        self::assertSame(1, (int) PdoQuery::statement($this->silentPdo(), 'SELECT 1')->fetchColumn());
    }

    public function testAFailingQueryThrowsInsteadOfReturningFalse(): void
    {
        $this->expectException(IoException::class);
        PdoQuery::statement($this->silentPdo(), 'SELECT * FROM table_that_does_not_exist');
    }
}
