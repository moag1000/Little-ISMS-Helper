<?php

declare(strict_types=1);

namespace App\Tests\Service\Ai;

use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Ai\PromptRedactor;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S37b (N3): redaction corpus. Each case is realistic free text and the strings that must
 * not survive; a pattern that stops matching turns one case red. A finding about a gap
 * goes in as a new case first.
 */
final class PromptRedactionCorpusTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function corpus(): iterable
    {
        yield 'IPv6 full' => ['Zugriff von 2001:0db8:85a3:0000:0000:8a2e:0370:7334 um 03:12 Uhr.', ['2001:0db8', '7334']];
        yield 'IPv6 compressed' => ['Angreifer-Adresse 2001:db8::ff00:42:8329 blockiert.', ['ff00:42:8329']];
        yield 'IPv6 loopback and link-local' => ['Scan von ::1 und fe80::1ff:fe23:4567:890a%eth0.', ['fe80', '890a']];
        yield 'MAC' => ['Gerät aa:bb:cc:dd:ee:ff und 00-1A-2B-3C-4D-5E im Netz.', ['aa:bb:cc', '3C-4D-5E']];
        yield 'IPv4' => ['Server 192.168.12.7 war betroffen.', ['192.168.12.7']];
        yield 'birth date with marker' => ['Der Betroffene (geb. 12.03.1985) bittet um Auskunft.', ['12.03.1985']];
        yield 'birth date long marker' => ['Geburtsdatum: 1985-03-12, Kundennummer: K-4711', ['1985-03-12', 'K-4711']];
        yield 'birth date english' => ['The requester, date of birth 03/12/1985, asks for erasure.', ['03/12/1985']];
        yield 'staff number' => ['Mitarbeiter mit Personalnummer 004711 hat den Laptop verloren.', ['004711']];
        yield 'staff number short marker' => ['Pers.-Nr. 99-1234 betroffen.', ['99-1234']];
        yield 'street and city' => ['Wohnanschrift: Musterstraße 12a, 10115 Berlin.', ['Musterstraße 12a', '10115']];
        yield 'street without city' => ['Er wohnt in der Hauptstr. 5 und schrieb uns.', ['Hauptstr. 5']];
        yield 'postcode and city only' => ['Absender aus 80331 München.', ['80331 München']];
        yield 'addressed name' => ['Frau Dr. Anna Beispiel hat per Brief widersprochen. Herr Schulz-Meier rief an.', ['Beispiel', 'Schulz-Meier']];
        yield 'english addressed name' => ['Mr. John Smith requested a copy of his data.', ['Smith']];
        yield 'phone' => ['Rückruf unter +49 171 2345678 oder 030 1234567.', ['2345678', '1234567']];
        yield 'mail and iban' => ['Kontakt max@beispiel.de, IBAN DE89 3704 0044 0532 0130 00.', ['max@beispiel.de', 'DE89 3704']];
    }

    /** @param list<string> $mustNotSurvive */
    #[Test]
    #[DataProvider('corpus')]
    public function personalDataDoesNotSurvive(string $text, array $mustNotSurvive): void
    {
        $out = $this->redactor()->redact($text, new Tenant());

        foreach ($mustNotSurvive as $needle) {
            self::assertStringNotContainsString($needle, $out, sprintf('"%s" survived in: %s', $needle, $out));
        }
    }

    #[Test]
    public function firstNamesAndKnownNamesAreReplaced(): void
    {
        $user = new User();
        $user->setFirstName('Erika');
        $user->setLastName('Mustermann');

        $out = $this->redactor([$user])->redact(
            'Erika hat angerufen, Herr Okafor-Nwosu bestätigte es, Lena Brandt wartet.',
            new Tenant(),
            ['Lena Brandt'],
        );

        self::assertStringNotContainsString('Erika', $out);
        self::assertStringNotContainsString('Okafor', $out);
        self::assertStringNotContainsString('Brandt', $out);
        self::assertStringNotContainsString('Lena', $out);
    }

    #[Test]
    public function ordinaryTextSurvives(): void
    {
        $text = 'Frist 07.11.2026, CVSS 9.8, Version 4.0.0, Maßnahme A.5.23 um 14:30 Uhr, 3 von 5 Kontrollen, Mark ist ein Name, mark ein Verb.';
        $out = $this->redactor()->redact($text, new Tenant());

        foreach (['07.11.2026', '9.8', '4.0.0', 'A.5.23', '14:30', '3 von 5', 'mark ein Verb'] as $keep) {
            self::assertStringContainsString($keep, $out);
        }
    }

    /** @param list<User> $users */
    private function redactor(array $users = []): PromptRedactor
    {
        $userRepo = $this->createStub(EntityRepository::class);
        $userRepo->method('findBy')->willReturn($users);
        $personRepo = $this->createStub(EntityRepository::class);
        $personRepo->method('findBy')->willReturn([]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([
            [User::class, $userRepo],
            [Person::class, $personRepo],
        ]);

        return new PromptRedactor($em);
    }
}
