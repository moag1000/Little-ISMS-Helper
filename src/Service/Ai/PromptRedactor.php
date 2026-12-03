<?php

declare(strict_types=1);

namespace App\Service\Ai;

use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Replaces personal data before a prompt leaves the house (GDPR Art. 5 (1)
 * c, Art. 25): e-mail addresses, phone numbers, IBANs, IPv4/IPv6 and MAC
 * addresses, postal addresses, birth dates, staff numbers, addressed names
 * ("Frau Muster") and the names of the organisation's accounts and persons
 * (full, last and first names). Placeholders keep the text readable for the
 * model ("[Person 1]"). Used for external endpoints unless the organisation
 * allowed personal data explicitly.
 *
 * Pattern matching is a net, not a guarantee: free text about data subjects
 * (DSR, breach) never goes to an external endpoint at all — see
 * {@see AiAssistant::proposeJson()} — and callers that know the data
 * subject's name hand it in as `$knownNames`.
 */
class PromptRedactor implements ResetInterface
{
    private const array PATTERNS = [
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i' => '[E-Mail]',
        '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){3,7}(?:\s?[A-Z0-9]{1,4})?\b/' => '[IBAN]',
        // MAC before IPv6: aa:bb:cc:dd:ee:ff is six groups of two.
        '/\b[0-9A-F]{2}(?:[:-][0-9A-F]{2}){5}\b/i' => '[MAC]',
        '/\b(?:\d{1,3}\.){3}\d{1,3}\b/' => '[IP]',
        // Birth date with its marker (a bare date is a deadline, not personal data).
        '/\b(geb(?:oren)?\.?(?:\s+am)?|geburtsdatum|geburtstag|date of birth|dob|born(?:\s+on)?|d\.o\.b\.)\s*[:.]?\s*\d{1,4}[.\/-]\d{1,2}[.\/-]\d{1,4}/iu' => '[Geburtsdatum]',
        // Staff / personnel / customer numbers with their marker.
        '/\b(personalnummer|personal-?nr\.?|pers\.-?\s?nr\.?|mitarbeiter(?:nummer|-?nr\.?)|employee\s+(?:id|number|no\.?)|staff\s+(?:id|number)|kundennummer|kunden-?nr\.?|matrikelnummer)\s*[:#]?\s*[A-Z0-9][A-Z0-9\/-]{2,}/iu' => '[Nummer]',
        // German street + house number, optional postcode and city.
        '/\b[A-ZÄÖÜ][\wäöüß.-]*(?:straße|strasse|str\.|weg|allee|platz|gasse|ring|damm|ufer|chaussee)\s+\d{1,4}\s?[a-z]?(?:\s*,?\s*\d{5}\s+[A-ZÄÖÜ][\wäöüß-]+)?/u' => '[Adresse]',
        '/\b\d{5}\s+[A-ZÄÖÜ][a-zäöüß]{2,}(?:[ -][A-ZÄÖÜ][a-zäöüß]+)?\b/u' => '[Adresse]',
        // Starts with +, 00 or 0 and has no dots, so dates (07.11.2026, 2026-11-07) survive.
        '/(?<![\w.])(?:\+|0)\d[\d \/()-]{6,}\d(?!\w|\.\d)/' => '[Telefon]',
    ];

    /**
     * "Herr Müller", "Frau Dr. Anna Beispiel", "Mr. Smith": a form of address followed by
     * one to three capitalised words.
     */
    private const string ADDRESSED_NAME = '/\b(Herrn?|Frau|Fr\.|Hr\.|Dr\.|Prof\.(?:\s+Dr\.)?|Mr\.?|Mrs\.?|Ms\.?|Miss)\s+(?:Dr\.\s+)?[A-ZÄÖÜ][\wäöüß\'-]+(?:\s+[A-ZÄÖÜ][\wäöüß\'-]+){0,2}/u';

    /** @var array<int, list<string>> tenant id => names, longest first */
    private array $names = [];

    /** @var array<int, list<string>> tenant id => given names */
    private array $firstNames = [];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function reset(): void
    {
        $this->names = [];
        $this->firstNames = [];
    }

    /**
     * @param list<string> $knownNames names the caller knows to be personal data (a data subject)
     */
    public function redact(string $text, Tenant $tenant, array $knownNames = []): string
    {
        // Names first: an address pattern must not eat half a name, a name must not break "Herr X".
        $text = (string) preg_replace(self::ADDRESSED_NAME, '$1 [Person]', $text);
        $names = $this->namesOf($tenant);
        foreach ($this->nameVariants($knownNames) as $extra) {
            if (!in_array($extra, $names, true)) {
                array_unshift($names, $extra);
            }
        }
        foreach ($names as $i => $name) {
            $text = (string) preg_replace('/\b' . preg_quote($name, '/') . '\b/iu', sprintf('[Person %d]', $i + 1), $text);
        }
        foreach ($this->firstNamesOf($tenant) as $first) {
            // Case-sensitive and capitalised only: "Mark" the name, not "mark" the verb.
            $text = (string) preg_replace('/(?<![\w-])' . preg_quote($first, '/') . '(?![\w-])/u', '[Person]', $text);
        }

        $text = (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);

        return $this->redactIpv6($text);
    }

    /**
     * IPv6 in any notation (full, compressed, with zone or embedded IPv4): candidates are runs of
     * hex digits, colons and dots with at least two colons, kept only when PHP accepts them as an
     * address — so "14:30" and "A.5.23" stay.
     */
    private function redactIpv6(string $text): string
    {
        return (string) preg_replace_callback(
            '/(?<![\w:.])(?=[0-9A-F:.]*:[0-9A-F:.]*:)[0-9A-F:.]{2,45}(?:%\w+)?(?![\w:])/i',
            static function (array $m): string {
                $candidate = rtrim($m[0], '.');
                $address = explode('%', $candidate)[0];

                return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                    ? '[IP]' . substr($m[0], strlen($candidate))
                    : $m[0];
            },
            $text,
        );
    }

    /**
     * @param list<string> $names
     * @return list<string> full names and their parts of at least 3 characters, longest first
     */
    private function nameVariants(array $names): array
    {
        $variants = [];
        foreach ($names as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $variants[] = $name;
            foreach (preg_split('/[\s,]+/u', $name) ?: [] as $part) {
                $variants[] = $part;
            }
        }
        $variants = array_values(array_unique(array_filter($variants, static fn (string $n): bool => mb_strlen($n) >= 3)));
        usort($variants, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $variants;
    }

    /** @return list<string> given names of the organisation's accounts and persons (4+ characters) */
    private function firstNamesOf(Tenant $tenant): array
    {
        $id = (int) $tenant->getId();
        if (isset($this->firstNames[$id])) {
            return $this->firstNames[$id];
        }
        $names = [];
        foreach ($this->entityManager->getRepository(User::class)->findBy(['tenant' => $tenant]) as $user) {
            $names[] = trim((string) $user->getFirstName());
        }
        foreach ($this->entityManager->getRepository(Person::class)->findBy(['tenant' => $tenant]) as $person) {
            $names[] = (string) trim((string) (preg_split('/\s+/u', trim((string) $person->getFullName()))[0] ?? ''), ',;');
        }
        $names = array_values(array_unique(array_filter($names, static fn (string $n): bool => mb_strlen($n) >= 4 && preg_match('/^\p{Lu}/u', $n) === 1)));

        return $this->firstNames[$id] = $names;
    }

    /** @return list<string> */
    private function namesOf(Tenant $tenant): array
    {
        $id = (int) $tenant->getId();
        if (isset($this->names[$id])) {
            return $this->names[$id];
        }
        $names = [];
        foreach ($this->entityManager->getRepository(User::class)->findBy(['tenant' => $tenant]) as $user) {
            $names[] = trim((string) $user->getFullName());
            $names[] = trim((string) $user->getLastName());
        }
        foreach ($this->entityManager->getRepository(Person::class)->findBy(['tenant' => $tenant]) as $person) {
            $names[] = trim((string) $person->getFullName());
        }
        // Only names with at least 3 characters: "IT" or "Al" would eat ordinary words.
        $names = array_values(array_unique(array_filter($names, static fn (string $n): bool => mb_strlen($n) >= 3)));
        usort($names, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $this->names[$id] = $names;
    }
}
