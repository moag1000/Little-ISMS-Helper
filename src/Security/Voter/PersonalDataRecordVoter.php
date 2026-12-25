<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Attribute\PersonalDataResource;
use App\Entity\Person;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * S33 (GDPR Art. 5 (1) f, 25, 32): who may open a record that describes a person as a
 * whole — a class marked `#[PersonalDataResource]` without a field list (data subject
 * request, data breach, consent, …). The same line the assistant connection draws
 * ({@see \App\Mcp\PersonalDataPolicy}), now for the web pages too.
 *
 * Granted to
 * - ROLE_MANAGER and above (the data protection officer's role inherits it);
 * - the person responsible for the record (`RECORD_RESPONSIBLE`: owner, assignee,
 *   deputy, holder of the duty's role — {@see RecordResponsibleVoter}).
 *
 * Not granted to the read-only reviewer roles (auditor, top management, group roles)
 * unless they are responsible for the record: reading other people's requests is not a
 * review task. Lists and the global search filter with the same attribute, record by
 * record, so list and detail page follow one rule.
 *
 * `#[IsGranted(PersonalDataRecordVoter::VIEW, subject: 'dsr')]`. Gate 104
 * (`PersonalDataReadRule`) finds every page of such a class.
 *
 * S37a — records with personal FIELDS (person, supplier and interested-party contacts: class marked
 * `#[PersonalDataResource(fields: [...])]`) have a page every account of the organisation may open, but the
 * marked fields (contact, badge, access validity, notes) belong to {@see self::VIEW_FIELDS}: managers (DPO
 * included), the responsible, and the person's own record (`Person::linkedUser`). Templates ask
 * `is_granted('PERSONAL_FIELDS_VIEW', record)`, REST and MCP answers lose the fields through
 * {@see \App\Serializer\PersonalFieldsNormalizer} — the same rule on every path, read from the attribute.
 * @extends Voter<string, mixed>
 */
final class PersonalDataRecordVoter extends Voter
{
    public const string VIEW = 'PERSONAL_DATA_VIEW';

    /** S37a: may this account see the personal fields of the record (contact, badge, access validity, notes)? */
    public const string VIEW_FIELDS = 'PERSONAL_FIELDS_VIEW';

    /** @var array<string, bool> */
    private array $wholeClass = [];

    /** @var array<string, bool> */
    private array $marked = [];

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($attribute === self::VIEW || $attribute === self::VIEW_FIELDS) && is_object($subject);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive() || !is_object($subject)) {
            return false;
        }
        $class = $subject::class;
        if ($attribute === self::VIEW_FIELDS ? !$this->isMarked($class) : !$this->describesPerson($class)) {
            // Not a record about a person (or no personal fields on it): the page's own rules decide.
            return true;
        }
        if ($this->accessDecisionManager->decide($token, ['ROLE_MANAGER'])) {
            return true;
        }
        if ($attribute === self::VIEW_FIELDS && $subject instanceof Person
            && $subject->getLinkedUser()?->getId() !== null && $subject->getLinkedUser()->getId() === $user->getId()) {
            return true; // one's own record
        }

        return $this->accessDecisionManager->decide($token, [RecordResponsibleVoter::RESPONSIBLE], $subject);
    }

    /** Is the class marked `#[PersonalDataResource]` at all (whole or field level)? */
    private function isMarked(string $class): bool
    {
        if (is_subclass_of($class, \Doctrine\Persistence\Proxy::class)) {
            $class = (string) get_parent_class($class);
        }

        return $this->marked[$class] ??= class_exists($class)
            && (new \ReflectionClass($class))->getAttributes(PersonalDataResource::class) !== [];
    }

    /** Is the class marked `#[PersonalDataResource]` as a whole (no field list)? */
    private function describesPerson(string $class): bool
    {
        if (is_subclass_of($class, \Doctrine\Persistence\Proxy::class)) {
            $class = (string) get_parent_class($class); // a lazy-loaded record's proxy class carries no attributes
        }
        if (!array_key_exists($class, $this->wholeClass)) {
            $attributes = class_exists($class)
                ? (new \ReflectionClass($class))->getAttributes(PersonalDataResource::class)
                : [];
            $this->wholeClass[$class] = $attributes !== [] && !$attributes[0]->newInstance()->isFieldLevel();
        }

        return $this->wholeClass[$class];
    }
}
