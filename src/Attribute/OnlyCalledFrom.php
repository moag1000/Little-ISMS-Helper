<?php

declare(strict_types=1);

namespace App\Attribute;

use Attribute;

/**
 * G1a (Welle 13): a method that only its owner may call — a write the tool must make through one path (the
 * status of a lifecycle record through LifecycleService, a fulfilment's percentage through
 * FulfillmentDerivationService). The rule sits on the method, so it holds for every caller, also the one nobody
 * thought of (import, REST, MCP, restore, a job).
 *
 * Enforced by the PHPStan rule `OnlyCalledFromRule` (Gate 85/lifecycle, see scripts/README.md): a call from any
 * other class fails — in every spelling (`->m()`, `?->m()`, first-class callable, `[$o, 'm']`, call_user_func, a
 * name folded from constants) and as a DQL/SQL `UPDATE` or QueryBuilder `->update()->set()` of the property the
 * setter writes. The declaring class may always call it. A reviewed exception carries the marker comment on the
 * line (`// @only-called-from-ok: <reason>`, or the marker given here). `tests/PHPStan/Rule/OnlyCalledFromContractTest`
 * keeps the attribute on every setStatus() of a lifecycle entity and on the fulfilment writers.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class OnlyCalledFrom
{
    /** Status changes of lifecycle records: LifecycleService and its listeners. */
    public const LIFECYCLE = 'lifecycle';

    /** A requirement fulfilment's percentage and status: FulfillmentDerivationService (CLAUDE.md, Gate 85). */
    public const FULFILLMENT = 'fulfillment';

    /**
     * Shared rules, used as `#[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]`. The identifiers keep the names
     * of the rules this attribute replaced, so the inline ignores and markers written for those rules stay valid.
     */
    public const PRESETS = [
        self::LIFECYCLE => [
            'callers' => ['App\\Lifecycle\\'],
            'reason' => 'status changes go through LifecycleService::transition() (audit log, roles, tenant guard)',
            'marker' => '@only-called-from-ok',
            'identifier' => 'lifecycle.directSetStatus',
        ],
        self::FULFILLMENT => [
            'callers' => ['App\\Service\\Compliance\\Fulfillment\\'],
            'reason' => 'a fulfilment is derived by FulfillmentDerivationService (refresh/override/setManual)',
            'marker' => '@fulfillment-writer-ok',
            'identifier' => 'gate85.secondWriter',
        ],
    ];

    /**
     * @param list<string> $callers class names or namespace prefixes ending in `\` that may call besides the
     *                              declaring class
     * @param string $reason why — shown in the error
     * @param string $marker comment marker of a reviewed exception on the calling line
     * @param string $identifier PHPStan error identifier
     * @param string|null $preset a key of PRESETS instead of the four values
     */
    public function __construct(
        public array $callers = [],
        public string $reason = '',
        public string $marker = '@only-called-from-ok',
        public string $identifier = 'onlyCalledFrom.call',
        public ?string $preset = null,
    ) {
    }
}
