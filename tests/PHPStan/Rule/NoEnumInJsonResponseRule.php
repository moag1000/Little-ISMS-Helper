<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;

/**
 * Forbids putting a pure (non-backed) enum into a JSON payload.
 *
 * json_encode() serialises a backed enum to its value (PHP 8.1+, the Symfony serializer does the same) but cannot
 * serialise a pure enum without JsonSerializable: json_encode() returns false, the response body becomes "null"
 * and the endpoint answers 500 — at runtime only, on whichever branch happens to carry the enum. A backed enum is
 * therefore not reported (it would be a false positive: the payload is correct).
 *
 * Replaces the textual check_enum_to_json_unwrap.py, which matched `getStatus()` by name and therefore flagged
 * five call sites whose getters all return string. This rule resolves the payload's actual TYPE instead
 * (G115-G121, welle 13): a variable (`$p = ['s' => $enum]`), `array_merge()`, `compact()`, `array_map()` results
 * (`array<array{s: E}>`), constant arrays and the public properties of a payload object are all read from the type;
 * `json_encode($payload)` is checked like a response because the failure is the same.
 *
 * @implements Rule<Node>
 */
final class NoEnumInJsonResponseRule implements Rule
{
    private const DEPTH = 5;

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $payload = $this->payload($node);
        if ($payload === null) {
            return [];
        }

        $errors = [];
        foreach ($this->enumsIn($scope->getType($payload), $scope, null, 0) as [$key, $className]) {
            $errors[$key . '|' . $className] = RuleErrorBuilder::message(sprintf(
                'Pure enum %s is placed in a JSON payload%s. json_encode() cannot serialise a non-backed enum '
                . 'without JsonSerializable — the body becomes "null" and the endpoint answers 500. '
                . 'Pass a string (e.g. ->name) or make the enum JsonSerializable.',
                $className,
                $key !== null ? sprintf(' under key "%s"', $key) : '',
            ))
            ->identifier('json.enumPayload')
            ->build();
        }

        return array_values($errors);
    }

    /** The expression handed to a JSON response (or to json_encode), or null if this node is neither. */
    private function payload(Node $node): ?Expr
    {
        if ($node instanceof Expr\New_ && $node->class instanceof Node\Name) {
            if (!str_ends_with($node->class->toString(), 'JsonResponse') || $node->isFirstClassCallable()) {
                return null;
            }

            return ($node->getArgs()[0] ?? null)?->value;
        }

        // $this->json([...]) — AbstractController helper (PHPStan hands `?->` to rules as a MethodCall too)
        if ($node instanceof Expr\MethodCall
            && $node->name instanceof Node\Identifier
            && $node->name->toLowerString() === 'json'
            && !$node->isFirstClassCallable()
        ) {
            return ($node->getArgs()[0] ?? null)?->value;
        }

        // json_encode($payload) — G121: the same failure one step earlier
        if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
            && strtolower(ltrim($node->name->toString(), '\\')) === 'json_encode'
            && !$node->isFirstClassCallable()
        ) {
            return ($node->getArgs()[0] ?? null)?->value;
        }

        return null;
    }

    /**
     * @return list<array{0: string|null, 1: string}>
     */
    private function enumsIn(Type $type, Scope $scope, ?string $key, int $depth): array
    {
        if ($depth > self::DEPTH) {
            return [];
        }
        $found = [];

        foreach ($type->getConstantArrays() as $array) {
            foreach ($array->getKeyTypes() as $i => $keyType) {
                $names = $keyType->getConstantScalarValues();
                $found = [...$found, ...$this->enumsIn($array->getValueTypes()[$i], $scope, (string) ($names[0] ?? ''), $depth + 1)];
            }
        }
        if ($type->getConstantArrays() === [] && $type->isArray()->yes()) {
            $found = [...$found, ...$this->enumsIn($type->getIterableValueType(), $scope, $key, $depth + 1)];
        }

        foreach ($type->getObjectClassReflections() as $class) {
            if ($class->isEnum()) {
                // A backed enum encodes to its value; a JsonSerializable one encodes as it says.
                if (!$class->isBackedEnum() && !$class->hasMethod('jsonSerialize')) {
                    $found[] = [$key, $class->getName()];
                }
                continue;
            }
            if ($class->is(\JsonSerializable::class)) {
                continue;
            }
            // G117: json_encode() writes the public properties of a plain object.
            foreach ($class->getNativeReflection()->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->isStatic()) {
                    continue;
                }
                $name = $property->getName();
                if ($class->hasInstanceProperty($name)) {
                    $found = [...$found, ...$this->enumsIn(
                        $class->getInstanceProperty($name, $scope)->getReadableType(),
                        $scope,
                        $name,
                        $depth + 1,
                    )];
                }
            }
        }

        return $found;
    }
}
