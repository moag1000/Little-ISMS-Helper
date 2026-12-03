<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use App\Tests\PHPStan\Rule\Gate\GateRuleTestCase;
use PHPStan\Rules\Rule;
use PHPUnit\Framework\Attributes\Test;

/**
 * Background code (Command, Job, MessageHandler) reads tenant-owned entities only with the tenant in the query.
 *
 * @extends GateRuleTestCase<NoUnscopedTenantQueryInBackgroundRule>
 */
final class NoUnscopedTenantQueryInBackgroundRuleTest extends GateRuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoUnscopedTenantQueryInBackgroundRule(self::createReflectionProvider());
    }

    #[Test]
    public function unscopedReadsInEverySpelling(): void
    {
        $this->assertFixture('src/Job/GateFixture/UnscopedQueryJob.php');
    }
}
