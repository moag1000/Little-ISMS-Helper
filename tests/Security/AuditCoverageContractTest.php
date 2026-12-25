<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\EventSubscriber\AuditLogSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-27: every organisation-owned entity is audited by the Doctrine subscriber or is named in
 * `audit_coverage_gaps.txt`. The list is a ratchet: a new organisation-owned entity without audit fails here,
 * an entry that became audited (or no longer exists) must be removed — the list only shrinks.
 */
final class AuditCoverageContractTest extends KernelTestCase
{
    #[Test]
    public function everyOrganisationOwnedEntityIsAuditedOrListedAsAGap(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $owned = [];
        foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
            /** @var ClassMetadata $metadata */
            $association = $metadata->associationMappings['tenant'] ?? null;
            if ($association !== null && ($association['targetEntity'] ?? null) === Tenant::class) {
                $owned[] = $metadata->getReflectionClass()->getShortName();
            }
        }
        sort($owned);

        $gaps = array_values(array_filter(
            array_map('trim', file(__DIR__ . '/audit_coverage_gaps.txt', FILE_IGNORE_NEW_LINES) ?: []),
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#'),
        ));

        $unaudited = array_values(array_diff($owned, AuditLogSubscriber::AUDITED_ENTITIES));
        self::assertSame(
            [],
            array_values(array_diff($unaudited, $gaps)),
            'These organisation-owned entities are not audited: add them to AuditLogSubscriber::AUDITED_ENTITIES (or, with a reason in the PR, to audit_coverage_gaps.txt).',
        );
        self::assertSame(
            [],
            array_values(array_diff($gaps, $unaudited)),
            'These entries of audit_coverage_gaps.txt are audited now or gone: remove them (the list only shrinks).',
        );
    }
}
