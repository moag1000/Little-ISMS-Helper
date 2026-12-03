<?php

declare(strict_types=1);

namespace App\Tests\Doctrine;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * JSON_TEXT() is the one way to LIKE a json column (users.roles): PostgreSQL needs a cast, MySQL/MariaDB none.
 * Without the function the query fails on PostgreSQL ("operator does not exist: json ~~ unknown").
 */
final class JsonTextFunctionTest extends KernelTestCase
{
    #[Test]
    public function aJsonColumnIsLikedAsTextOnEveryPlatform(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $query = $em->createQuery('SELECT u.id FROM App\Entity\User u WHERE JSON_TEXT(u.roles) LIKE :role');
        $query->setParameter('role', '%"ROLE_ADMIN"%');

        $sql = $query->getSQL();
        self::assertIsString($sql);
        if ($em->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::assertMatchesRegularExpression('/CAST\(\w+\.roles AS TEXT\) LIKE/', $sql);
        } else {
            self::assertStringNotContainsString('CAST(', $sql);
            self::assertMatchesRegularExpression('/\w+\.roles LIKE/', $sql);
        }
        // and the database accepts it
        self::assertIsArray($query->getResult());
    }
}
