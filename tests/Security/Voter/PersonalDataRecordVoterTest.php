<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\DataSubjectRequest;
use App\Entity\Person;
use App\Entity\User;
use App\Security\Voter\PersonalDataRecordVoter;
use App\Security\Voter\RecordResponsibleVoter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** A record about a person as a whole is read only by managers and the responsible (S37). Mutation-tested. */
final class PersonalDataRecordVoterTest extends TestCase
{
    #[Test]
    public function aRecordAboutAPersonIsClosedToAPlainUser(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(new DataSubjectRequest(), $this->user(true)));
    }

    #[Test]
    public function managersAndTheResponsibleMayRead(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(new DataSubjectRequest(), $this->user(true), manager: true));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(new DataSubjectRequest(), $this->user(true), responsible: true));
    }

    #[Test]
    public function aDeactivatedOrAnonymousAccountNeverReads(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(new DataSubjectRequest(), $this->user(false), manager: true, responsible: true),
        );
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(new DataSubjectRequest(), null, manager: true, responsible: true),
        );
    }

    #[Test]
    public function aClassWithoutPersonalMarkerLeavesTheDecisionToThePage(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(new \stdClass(), $this->user(true)));
        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote(new \stdClass(), $this->user(true), attribute: PersonalDataRecordVoter::VIEW_FIELDS),
        );
    }

    #[Test]
    public function aPersonSeesTheirOwnFieldsButNotThoseOfOthers(): void
    {
        $me = $this->user(true, id: 7);
        $own = (new Person())->setLinkedUser($me);
        $other = (new Person())->setLinkedUser($this->user(true, id: 8));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($own, $me, attribute: PersonalDataRecordVoter::VIEW_FIELDS));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($other, $me, attribute: PersonalDataRecordVoter::VIEW_FIELDS));
        // The whole-record attribute never has the "own record" shortcut.
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($own, $me, attribute: PersonalDataRecordVoter::VIEW_FIELDS, subjectIsWhole: true));
    }

    private function vote(
        object $subject,
        ?User $user,
        bool $manager = false,
        bool $responsible = false,
        string $attribute = PersonalDataRecordVoter::VIEW,
        bool $subjectIsWhole = false,
    ): int {
        if ($subjectIsWhole) {
            $attribute = PersonalDataRecordVoter::VIEW;
            $subject = new DataSubjectRequest();
        }
        $adm = $this->createStub(AccessDecisionManagerInterface::class);
        $adm->method('decide')->willReturnCallback(
            static fn ($t, array $attrs): bool => match ($attrs[0]) {
                'ROLE_MANAGER' => $manager,
                RecordResponsibleVoter::RESPONSIBLE => $responsible,
                default => false,
            },
        );
        $token = $user instanceof User ? new UsernamePasswordToken($user, 'main', $user->getRoles()) : new NullToken();

        return (new PersonalDataRecordVoter($adm))->vote($token, $subject, [$attribute]);
    }

    private function user(bool $active, int $id = 1): User
    {
        $user = $this->createStub(User::class);
        $user->method('isActive')->willReturn($active);
        $user->method('getId')->willReturn($id);
        $user->method('getRoles')->willReturn(['ROLE_USER']);

        return $user;
    }
}
