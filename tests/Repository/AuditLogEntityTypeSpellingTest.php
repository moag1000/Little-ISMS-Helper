<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * #1769: old audit entries carry the class name (`App\Entity\AuditFreeze`), newer ones the short name. The filter
 * list names the record type once and the filter finds both spellings.
 */
final class AuditLogEntityTypeSpellingTest extends KernelTestCase
{
    #[Test]
    public function oneRecordTypeIsOneEntryInTheListAndOneFilter(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $repo = self::getContainer()->get(AuditLogRepository::class);
        $short = 'SpellingProbe' . random_int(1000, 9999);
        foreach (['App\\Entity\\' . $short, $short] as $type) {
            $log = (new AuditLog())->setEntityType($type)->setAction('create')->setUserName('probe@example.com');
            $log->setCreatedAt(new \DateTimeImmutable());
            $em->persist($log);
        }
        $em->flush();

        $listed = array_filter($repo->distinctValues('entityType'), static fn (string $v): bool => str_contains($v, $short));
        self::assertSame([$short], array_values($listed), 'listed once, under the short name');
        self::assertSame(2, $repo->countSearch(['entityType' => $short]), 'the filter finds both spellings');
        self::assertSame(2, $repo->countSearch(['entityType' => 'App\\Entity\\' . $short]));
    }
}
