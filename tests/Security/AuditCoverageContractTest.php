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

        $exempt = [];
        foreach (file(__DIR__ . '/audit_coverage_exempt.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (trim($line) === '' || str_starts_with($line, '#')) {
                continue;
            }
            [$name, $reason] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            self::assertNotSame('', $reason, sprintf('%s in audit_coverage_exempt.txt needs a reason after "|".', $name));
            $exempt[] = $name;
        }

        $unaudited = array_values(array_diff($owned, AuditLogSubscriber::AUDITED_ENTITIES));
        self::assertSame(
            [],
            array_values(array_diff($unaudited, $gaps, $exempt)),
            'These organisation-owned entities are not audited: add them to AuditLogSubscriber::AUDITED_ENTITIES (or, with a reason, to audit_coverage_exempt.txt).',
        );
        self::assertSame(
            [],
            array_values(array_diff($gaps, $unaudited)),
            'These entries of audit_coverage_gaps.txt are audited now or gone: remove them (the list only shrinks).',
        );
        self::assertSame(
            [],
            array_values(array_diff($exempt, $unaudited)),
            'These entries of audit_coverage_exempt.txt are audited now or gone: remove them.',
        );
        self::assertSame([], array_values(array_intersect($gaps, $exempt)), 'An entity is either a gap or exempt.');
    }
}
