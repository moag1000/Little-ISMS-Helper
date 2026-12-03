<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Fixtures\JsonEnum;

/** Backed enum for NoEnumInJsonResponseRuleTest. */
enum BackedState: string
{
    case Open = 'open';
}
