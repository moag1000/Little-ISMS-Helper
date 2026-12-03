<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use Doctrine\ORM\Mapping\JoinColumn;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * S43: a record that can be created over REST/MCP (POST) must be creatable. A required field (NotNull/NotBlank
 * or a NOT NULL relation) that the write group does not offer, and that the entity does not fill itself, makes
 * every create fail with 422 (BusinessContinuityPlan.businessProcess). A required `tenant` fails the same way:
 * the state processor sets it only after validation, so the entity must not validate it. Resources are
 * discovered from the ApiResource attributes.
 */
final class ApiCreateRequiredFieldsContractTest extends TestCase
{
    #[Test]
    public function everyRequiredFieldOfACreatableResourceIsWritableOrFilledByTheEntity(): void
    {
        $offenders = [];
        $checked = 0;
        foreach (glob(dirname(__DIR__, 2) . '/src/Entity/*.php') ?: [] as $file) {
            $class = 'App\\Entity\\' . basename($file, '.php');
            if (!class_exists($class)) {
                continue;
            }
            $rc = new \ReflectionClass($class);
            $resource = ($rc->getAttributes(ApiResource::class)[0] ?? null)?->newInstance();
            if (!$resource instanceof ApiResource || !$this->hasPost($resource) || $rc->isAbstract()) {
                continue;
            }
            ++$checked;
            $writeGroups = (array) ($resource->getDenormalizationContext()['groups'] ?? []);
            $blank = new $class();
            foreach ($rc->getProperties() as $property) {
                if (!$this->isRequired($property)) {
                    continue;
                }
                $filled = $property->isInitialized($blank) && $property->getValue($blank) !== null && $property->getValue($blank) !== [];
                if ($property->getName() === 'tenant') {
                    // The processor sets it after validation: a required tenant fails every POST.
                    if ($this->hasValidationConstraint($property)) {
                        $offenders[] = $rc->getShortName() . '::tenant (validated before the API sets it)';
                    }
                    continue;
                }
                if (!$filled && !$this->inGroups($property, $writeGroups)) {
                    $offenders[] = $rc->getShortName() . '::' . $property->getName() . ' (required, not in the write group)';
                }
            }
        }

        self::assertGreaterThan(10, $checked, 'the discovery found the creatable resources');
        self::assertSame([], $offenders, "Creating these over REST/MCP always fails:\n" . implode("\n", $offenders));
    }

    private function hasPost(ApiResource $resource): bool
    {
        foreach ($resource->getOperations() ?? [] as $operation) {
            if ($operation instanceof Post) {
                return true;
            }
        }

        return false;
    }

    private function hasValidationConstraint(\ReflectionProperty $p): bool
    {
        return $p->getAttributes(NotNull::class) !== [] || $p->getAttributes(NotBlank::class) !== [];
    }

    private function isRequired(\ReflectionProperty $p): bool
    {
        if ($this->hasValidationConstraint($p)) {
            return true;
        }
        foreach ($p->getAttributes(JoinColumn::class) as $join) {
            if (($join->getArguments()['nullable'] ?? true) === false) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $writeGroups */
    private function inGroups(\ReflectionProperty $p, array $writeGroups): bool
    {
        foreach ($p->getAttributes(Groups::class) as $attribute) {
            if (array_intersect($attribute->newInstance()->groups, $writeGroups) !== []) {
                return true;
            }
        }

        return false;
    }
}
