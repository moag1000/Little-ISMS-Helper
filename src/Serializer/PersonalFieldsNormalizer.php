<?php

declare(strict_types=1);

namespace App\Serializer;

use App\Attribute\PersonalDataResource;
use App\Security\Voter\PersonalDataRecordVoter;
use ArrayObject;
use Doctrine\Persistence\Proxy;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * S37a (GDPR Art. 5 (1) c, 25; ISO 27001 A.5.34): the REST answer — and with it the assistant connection, whose
 * `ApiResourceGateway` runs REST operations as sub-requests — drops the personal fields of a record whose
 * class is marked `#[PersonalDataResource(fields: [...])]` unless the account may see them
 * ({@see PersonalDataRecordVoter::VIEW_FIELDS}: manager, responsible, one's own person record).
 * The field list is read from the attribute, so a new marked class needs no new code here.
 * Pages ask the same voter, so UI, REST and MCP show one set of fields.
 *
 * Without a token (a console command or a job serialising for itself) nothing is dropped: the rule guards
 * what a logged-in caller receives.
 */
final class PersonalFieldsNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = 'PERSONAL_FIELDS_NORMALIZER_ALREADY_CALLED';

    /** @var array<string, list<string>> */
    private array $fieldsOfClass = [];

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    /** @return array<string, mixed>|string|int|float|bool|\ArrayObject<string, mixed>|null */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|ArrayObject|null
    {
        $context[self::ALREADY_CALLED . '_' . spl_object_id($object)] = true;
        $data = $this->normalizer->normalize($object, $format, $context);
        if (!is_array($data) || $this->tokenStorage->getToken() === null) {
            return $data;
        }
        if ($this->authorization->isGranted(PersonalDataRecordVoter::VIEW_FIELDS, $object)) {
            return $data;
        }
        foreach ($this->fieldsOf($object::class) as $field) {
            unset($data[$field]);
        }

        return $data;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return is_object($data)
            && !isset($context[self::ALREADY_CALLED . '_' . spl_object_id($data)])
            && $this->fieldsOf($data::class) !== [];
    }

    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }

    /** @return list<string> the fields a class marks as personal (empty: none, or the whole record is personal) */
    private function fieldsOf(string $class): array
    {
        if (is_subclass_of($class, Proxy::class)) {
            $class = (string) get_parent_class($class);
        }
        if (!isset($this->fieldsOfClass[$class])) {
            $attributes = class_exists($class)
                ? (new \ReflectionClass($class))->getAttributes(PersonalDataResource::class)
                : [];

            $this->fieldsOfClass[$class] = $attributes === [] ? [] : $attributes[0]->newInstance()->fields;
        }

        return $this->fieldsOfClass[$class];
    }
}
