<?php

declare(strict_types=1);

namespace App\Controller\GateFixture;

use App\Tests\PHPStan\Rule\Fixtures\JsonEnum\BackedState;
use App\Tests\PHPStan\Rule\Fixtures\JsonEnum\PureState;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;

final class StateBag
{
    public function __construct(public PureState $state, public string $label = '')
    {
    }
}

final class SafeBag
{
    public function __construct(private PureState $state, public string $label = '')
    {
    }
}

/** NoEnumInJsonResponseRule fixture (G115-G121): every `expect:` line is a mutation the rule must report. */
final class JsonEnumController extends AbstractController
{
    private const CASES = ['s' => PureState::Open];

    public function literal(PureState $enum): JsonResponse
    {
        return new JsonResponse(['s' => $enum]); // expect: json.enumPayload
    }

    public function viaVariable(PureState $enum): JsonResponse
    {
        $payload = ['s' => $enum];

        return new JsonResponse($payload); // expect: json.enumPayload
    }

    public function viaMerge(PureState $enum): JsonResponse
    {
        return $this->json(array_merge(['a' => 1], ['s' => $enum])); // expect: json.enumPayload
    }

    public function nullsafe(PureState $enum): JsonResponse
    {
        return $this?->json(['s' => $enum]); // expect: json.enumPayload
    }

    public function viaCompact(PureState $enum): JsonResponse
    {
        $s = $enum;

        return new JsonResponse(compact('s')); // expect: json.enumPayload
    }

    /** @param list<PureState> $enums */
    public function viaArrayMap(array $enums): JsonResponse
    {
        return new JsonResponse(['rows' => array_map(static fn (PureState $e): array => ['s' => $e], $enums)]); // expect: json.enumPayload
    }

    public function constantArray(): JsonResponse
    {
        return new JsonResponse(self::CASES); // expect: json.enumPayload
    }

    public function objectWithPublicEnum(PureState $enum): JsonResponse
    {
        return $this->json(['bag' => new StateBag($enum)]); // expect: json.enumPayload
    }

    public function jsonEncoded(PureState $enum): JsonResponse
    {
        return new JsonResponse(json_encode(['s' => $enum]), 200, [], true); // expect: json.enumPayload
    }

    public function backedIsFine(BackedState $enum): JsonResponse
    {
        return new JsonResponse(['s' => $enum, 'v' => array_merge([], ['s' => $enum])]);
    }

    public function unwrapped(PureState $enum): JsonResponse
    {
        return new JsonResponse(['s' => $enum->name, 'bag' => new SafeBag($enum)]);
    }
}
