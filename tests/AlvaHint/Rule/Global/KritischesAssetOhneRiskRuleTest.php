<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint\Rule\Global;

use App\AlvaHint\Rule\Global\KritischesAssetOhneRiskRule;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\AssetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class KritischesAssetOhneRiskRuleTest extends TestCase
{
    /** @return array{0: KritischesAssetOhneRiskRule, 1: \ArrayObject<int, string>} */
    private function ruleCounting(int $count): array
    {
        $dql = new \ArrayObject();
        $query = $this->createMock(Query::class);
        $query->method('setParameter')->willReturnSelf();
        $query->method('getSingleScalarResult')->willReturn($count);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('createQuery')->willReturnCallback(
            function (string $q) use ($dql, $query): Query {
                $dql[] = $q;

                return $query;
            },
        );

        return [new KritischesAssetOhneRiskRule($this->createMock(AssetRepository::class), $em), $dql];
    }

    /** #1206: a retired or disposed asset needs no risk, so it must not keep the hint alive. */
    #[Test]
    public function queryLeavesRetiredAndDisposedAssetsOut(): void
    {
        [$rule, $dql] = $this->ruleCounting(0);

        self::assertNull($rule->evaluate(new Tenant(), new User()));
        self::assertCount(1, $dql);
        self::assertMatchesRegularExpression("/a\\.status NOT IN \\('retired', 'disposed'\\)/", $dql[0]);
    }

    #[Test]
    public function hintCarriesTheCount(): void
    {
        [$rule] = $this->ruleCounting(3);

        $hint = $rule->evaluate(new Tenant(), new User());

        self::assertNotNull($hint);
        self::assertSame('global.kritisches_asset_ohne_risk', $hint->key);
        self::assertSame(['%count%' => '3'], $hint->bodyTranslationParams);
    }
}
