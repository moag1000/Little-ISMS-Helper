<?php

declare(strict_types=1);

namespace App\Tests\Service\Privacy;

use App\Entity\Person;
use App\Entity\PhysicalAccessLog;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\PersonRepository;
use App\Service\AuditLogger;
use App\Service\Privacy\PersonErasure;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonErasureTest extends TestCase
{
    #[Test]
    public function anonymisesPersonAndAccessLogButKeepsTheLogRow(): void
    {
        $tenant = new Tenant();
        $person = (new Person())->setFullName('Max Mustermann')->setEmail('max@example.com')->setPhone('123')
            ->setCompany('ACME')->setBadgeId('B-1')->setNotes('VIP');
        $log = (new PhysicalAccessLog())->setPersonName('Max Mustermann')->setBadgeId('B-1')->setCompany('ACME')
            ->setEscortedBy('Erika')->setNotes('Notiz')->setLocation('Serverraum');
        $person->addAccessLog($log);

        $repository = $this->createMock(PersonRepository::class);
        $repository->expects($this->once())->method('findBy')
            ->with(['email' => 'max@example.com', 'tenant' => $tenant], null, 50)->willReturn([$person]);
        $audit = $this->createMock(AuditLogger::class);
        $audit->expects($this->once())->method('logCustom')->with('person_erased');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $em->expects($this->never())->method('remove');

        $result = (new PersonErasure($em, $repository, $audit))->eraseByEmail($tenant, 'max@example.com');

        self::assertSame(['erased' => 1, 'skipped_linked' => 0], $result);
        self::assertNull($person->getEmail());
        self::assertNull($person->getPhone());
        self::assertNull($person->getCompany());
        self::assertNull($person->getBadgeId());
        self::assertNull($person->getNotes());
        self::assertStringStartsWith('Anonymisiert', (string) $person->getFullName());
        self::assertSame('Anonymisiert', $log->getPersonName());
        self::assertNull($log->getEscortedBy());
        self::assertSame('Serverraum', $log->getLocation(), 'the access event itself stays');
    }

    #[Test]
    public function personWithAccountIsSkipped(): void
    {
        $person = (new Person())->setFullName('Mia')->setEmail('mia@example.com')->setLinkedUser(new User());
        $repository = $this->createMock(PersonRepository::class);
        $repository->method('findBy')->willReturn([$person]);
        $audit = $this->createMock(AuditLogger::class);
        $audit->expects($this->never())->method('logCustom');

        $result = (new PersonErasure($this->createMock(EntityManagerInterface::class), $repository, $audit))
            ->eraseByEmail(new Tenant(), 'mia@example.com');

        self::assertSame(['erased' => 0, 'skipped_linked' => 1], $result);
        self::assertSame('Mia', $person->getFullName());
    }

    #[Test]
    public function emptyEmailTouchesNothing(): void
    {
        $repository = $this->createMock(PersonRepository::class);
        $repository->expects($this->never())->method('findBy');

        $result = (new PersonErasure($this->createMock(EntityManagerInterface::class), $repository, $this->createMock(AuditLogger::class)))
            ->eraseByEmail(new Tenant(), '  ');

        self::assertSame(['erased' => 0, 'skipped_linked' => 0], $result);
    }
}
