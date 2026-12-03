<?php

declare(strict_types=1);

namespace App\Tests\Security;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Attribute\PersonalDataResource;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * S39 (GDPR Art. 5 (1) c, 25): a REST/MCP resource every ROLE_USER may list must not carry contact data in a field no
 * `#[PersonalDataResource]` marker covers. The earlier contract checked a fixed list of field names (email, phone, …) and
 * missed JSON and free-text fields that hold people (BC plan response team, participant lists, feedback).
 *
 * The discovery reads the entity classes themselves and finds a person detail in two independent ways, so a new class is
 * caught without anybody remembering it:
 *  - by shape: the property's documented structure names a contact key (`contact`, `email`, `phone`, `mobile`);
 *  - by role: the property is a list/free text of people (participants, observers, attendees, team members, stakeholders,
 *    feedback) — an association to another record is not one (it is an IRI, the other record's own rules decide).
 * A hit must be a marked field; a field that is no personal data goes into NOT_PERSON_DATA with its reason.
 */
final class PersonalFieldsDiscoveryContractTest extends TestCase
{
    private const string SHAPE = '/\b(e-?mail|phone|mobile|telephone|contact)\b\s*[:=>\'"]/i';

    private const string ROLE = '/participant|observer|attendee|stakeholder|team_?members?|roster|feedback|contactp|contacts?$/i';

    /** @var array<string, string> "<ShortClass>.<field>" => why it is no personal data */
    private const array NOT_PERSON_DATA = [
        'InterestedParty.feedback' => 'what the party expects of the ISMS (ISO 27001 4.2, management review input): organisation level, no individual',
        'ProcessingActivity.personalDataCategories' => 'categories of data (Art. 30 (1) c, e.g. "contact data"), not data of a person',
        'Training.attendeeCount' => 'a number',
    ];

    #[Test]
    public function everyPersonDetailOfAnOpenResourceIsMarked(): void
    {
        $failures = [];
        $seen = [];
        $classes = 0;
        foreach ($this->openResources() as $class) {
            ++$classes;
            $short = (new ReflectionClass($class))->getShortName();
            $marker = (new ReflectionClass($class))->getAttributes(PersonalDataResource::class)[0] ?? null;
            $marked = $marker?->newInstance();
            foreach ($this->readableFields($class) as $property) {
                $name = $property->getName();
                $reason = $this->personDetailReason($property);
                if ($reason === null) {
                    continue;
                }
                $key = $short . '.' . $name;
                if (isset(self::NOT_PERSON_DATA[$key])) {
                    $seen[$key] = true;
                    continue;
                }
                $covered = $marked !== null && (!$marked->isFieldLevel() || in_array($name, $marked->fields, true));
                if (!$covered) {
                    $failures[] = sprintf('%s: %s is read by every ROLE_USER and by the assistant — add it to #[PersonalDataResource(fields: [...])] or to NOT_PERSON_DATA with a reason', $key, $reason);
                }
            }
        }
        self::assertGreaterThan(15, $classes, 'the discovery found fewer open resources than exist');
        self::assertSame([], $failures);
        self::assertSame([], array_values(array_diff(array_keys(self::NOT_PERSON_DATA), array_keys($seen))), 'Stale NOT_PERSON_DATA entry.');
    }

    /** Mutation: the three S39 classes carry their fields; removing one makes the discovery above red. */
    #[Test]
    public function theContactFieldsOfTheNotfallplaeneAreMarked(): void
    {
        foreach ([
            \App\Entity\BusinessContinuityPlan::class => ['stakeholderContacts', 'responseTeamMembers', 'bcTeam'],
            \App\Entity\Training::class => ['participants', 'feedback'],
            \App\Entity\BCExercise::class => ['participants', 'observers'],
        ] as $class => $fields) {
            $marker = (new ReflectionClass($class))->getAttributes(PersonalDataResource::class)[0]->newInstance();
            self::assertSame([], array_diff($fields, $marker->fields), $class);
        }
    }

    /** @return iterable<class-string> entity classes whose collection every ROLE_USER may read */
    private function openResources(): iterable
    {
        foreach (glob(dirname(__DIR__, 2) . '/src/Entity/*.php') ?: [] as $file) {
            $class = 'App\\Entity\\' . basename($file, '.php');
            if (!class_exists($class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getAttributes(ApiResource::class) as $attribute) {
                foreach ($attribute->newInstance()->getOperations() ?? [] as $operation) {
                    if ($operation instanceof GetCollection && str_contains((string) $operation->getSecurity(), "'ROLE_USER'")) {
                        yield $class;
                        continue 3;
                    }
                }
            }
        }
    }

    /** @return list<ReflectionProperty> the properties a read group serialises */
    private function readableFields(string $class): array
    {
        $out = [];
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            foreach ($property->getAttributes(Groups::class) as $attribute) {
                $groups = (array) ($attribute->getArguments()[0] ?? $attribute->getArguments()['groups'] ?? []);
                if (array_filter($groups, static fn (string $g): bool => str_ends_with($g, ':read')) !== []) {
                    $out[] = $property;
                    break;
                }
            }
        }

        return $out;
    }

    private function personDetailReason(ReflectionProperty $property): ?string
    {
        foreach ($property->getAttributes() as $attribute) {
            if (in_array($attribute->getName(), [ORM\ManyToOne::class, ORM\ManyToMany::class, ORM\OneToMany::class, ORM\OneToOne::class], true)) {
                return null; // a link to a record: its own marker and voter decide
            }
        }
        if (preg_match(self::SHAPE, (string) $property->getDocComment()) === 1) {
            return 'its documented structure names a contact key';
        }
        if (preg_match(self::ROLE, $property->getName()) === 1) {
            return 'it is a list or text of people';
        }

        return null;
    }
}
