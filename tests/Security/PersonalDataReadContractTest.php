<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Attribute\PersonalDataResource;
use App\Entity\Person;
use App\Entity\User;
use App\Security\Voter\PersonalDataRecordVoter;
use App\Serializer\PersonalFieldsNormalizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * S37a — one read rule for every entity that describes people, found from the attribute and not from a list:
 * every class marked `#[PersonalDataResource]`
 *  - is denied by the read voter to an account without relation (plain ROLE_USER) and opened by a manager
 *    (whole record: {@see PersonalDataRecordVoter::VIEW}, personal fields: `VIEW_FIELDS`);
 *  - lists only properties that exist (a renamed field would silently leave the rule);
 *  - loses exactly its listed fields in the REST/MCP answer ({@see PersonalFieldsNormalizer}) when denied and
 *    keeps them when allowed, so UI, REST and the assistant follow one rule.
 * Pages of whole-record classes are Gate 104 (PHPStan `PersonalDataReadRule`); the rendered pages per role are
 * `tests/Controller/PersonalFieldsPagesTest` and `PersonalDataPagesTest`.
 *
 * Mutation counter-check: take the `VIEW_FIELDS` branch out of the voter, or `PersonalFieldsNormalizer` out of the
 * serializer, and this test is red.
 */
final class PersonalDataReadContractTest extends TestCase
{
    #[Test]
    public function everyMarkedEntityIsDeniedToAnAccountWithoutRelationAndOpenedForAManager(): void
    {
        $classes = self::markedClasses();
        self::assertGreaterThanOrEqual(8, \count($classes), 'discovery found (almost) no marked entities');

        foreach ($classes as $class => $marker) {
            $record = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $attributes = $marker->isFieldLevel() ? [PersonalDataRecordVoter::VIEW_FIELDS] : [PersonalDataRecordVoter::VIEW, PersonalDataRecordVoter::VIEW_FIELDS];
            foreach ($attributes as $attribute) {
                self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(false, false), $attribute, $record), sprintf('%s: %s opens for an account without relation', $class, $attribute));
                self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(true, false), $attribute, $record), sprintf('%s: %s refuses a manager', $class, $attribute));
                self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(false, true), $attribute, $record), sprintf('%s: %s refuses the responsible', $class, $attribute));
            }
        }
    }

    #[Test]
    public function aPersonSeesTheOwnRecordButNotAnothers(): void
    {
        $me = $this->user(7);
        $mine = new Person();
        $mine->setLinkedUser($me);
        $other = new Person();
        $other->setLinkedUser($this->user(8));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->voter(false, false), PersonalDataRecordVoter::VIEW_FIELDS, $mine, $me));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->voter(false, false), PersonalDataRecordVoter::VIEW_FIELDS, $other, $me));
    }

    #[Test]
    public function everyListedFieldIsAPropertyOfItsClass(): void
    {
        foreach (self::markedClasses() as $class => $marker) {
            foreach ($marker->fields as $field) {
                self::assertTrue((new \ReflectionClass($class))->hasProperty($field), sprintf('%s lists "%s", which is no property — renamed field?', $class, $field));
            }
        }
    }

    #[Test]
    public function theRestAnswerLosesExactlyTheListedFieldsWhenDeniedAndKeepsThemWhenAllowed(): void
    {
        foreach (self::markedClasses() as $class => $marker) {
            if (!$marker->isFieldLevel()) {
                continue;
            }
            $record = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $full = ['id' => 1, 'name' => 'n'] + array_fill_keys($marker->fields, 'x');

            $denied = $this->normalizer(false, $full)->normalize($record, 'json');
            self::assertSame(['id' => 1, 'name' => 'n'], $denied, $class . ': personal fields reach a caller who may not read them');

            $allowed = $this->normalizer(true, $full)->normalize($record, 'json');
            self::assertSame($full, $allowed, $class . ': the normalizer removes fields from a caller who may read them');

            self::assertTrue($this->normalizer(false, $full)->supportsNormalization($record, 'json'), $class . ': not supported by the normalizer');
        }
    }

    /** @return array<class-string, PersonalDataResource> */
    private static function markedClasses(): array
    {
        $found = [];
        $root = \dirname(__DIR__, 2) . '/src/Entity';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $class = 'App\\Entity\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), \strlen($root) + 1));
            if (!class_exists($class)) {
                continue;
            }
            $attributes = (new \ReflectionClass($class))->getAttributes(PersonalDataResource::class);
            if ($attributes !== []) {
                $found[$class] = $attributes[0]->newInstance();
            }
        }
        ksort($found);

        return $found;
    }

    private function voter(bool $manager, bool $responsible): PersonalDataRecordVoter
    {
        $decision = $this->createStub(AccessDecisionManagerInterface::class);
        $decision->method('decide')->willReturnCallback(
            static fn (TokenInterface $token, array $attributes, mixed $subject = null): bool => $attributes === ['ROLE_MANAGER'] ? $manager : $responsible,
        );

        return new PersonalDataRecordVoter($decision);
    }

    private function user(int $id): User
    {
        $user = new User();
        $user->setIsActive(true);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private function vote(PersonalDataRecordVoter $voter, string $attribute, object $record, ?User $as = null): int
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($as ?? $this->user(1));

        return $voter->vote($token, $record, [$attribute]);
    }

    /** @param array<string, mixed> $inner */
    private function normalizer(bool $allowed, array $inner): PersonalFieldsNormalizer
    {
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn($allowed);
        $storage = new TokenStorage();
        $storage->setToken($this->createStub(TokenInterface::class));
        $normalizer = new PersonalFieldsNormalizer($authorization, $storage);
        $delegate = $this->createStub(NormalizerInterface::class);
        $delegate->method('normalize')->willReturn($inner);
        $normalizer->setNormalizer($delegate);

        return $normalizer;
    }
}
