<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Service\PolicyWizard\DoraExtensionCatalogue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Policy-Wizard W4-A — DoraExtensionCatalogue unit tests.
 *
 * Verifies the 13-entry mapping (identity management merged into access control; backup, logging and network
 * security into the IT operations policy; continuity and threat intelligence into the incident policy) against the
 * §10 cross-mapping in `docs/plans/policy-wizard/03-dora-input.md`.
 */
final class DoraExtensionCatalogueTest extends TestCase
{
    #[Test]
    public function testExtensionMappingComplete(): void
    {
        $catalogue = new DoraExtensionCatalogue();

        // §10 cross-mapping after the merges of 2026-12-06: 13 ISO topics.
        self::assertSame(13, $catalogue->count(), 'catalogue must have exactly 13 ISO topics');

        // Every entry must yield a non-empty article-ref list — defends
        // against accidental `=> []` regressions.
        foreach ($catalogue->all() as $topic => $articles) {
            self::assertIsString($topic);
            self::assertNotEmpty($articles, sprintf('topic "%s" must list at least one article', $topic));
            foreach ($articles as $article) {
                self::assertIsString($article);
                self::assertStringStartsWith('Art. ', $article, 'article refs follow "Art. X" convention');
            }
        }

        // Network security's REPLACES is woven into the IT operations policy, no extension entry.
        self::assertArrayNotHasKey('network_security', $catalogue->all());
    }

    #[Test]
    public function testGetExtensionForKnownTopic(): void
    {
        $catalogue = new DoraExtensionCatalogue();

        // project_management → Art. 9.4.f (ICT project management)
        self::assertSame(['Art. 9.4.f'], $catalogue->getExtensionFor('project_management'));

        // cryptography → Art. 9.4.b (DORA §2.7 vs ISO A.8.24)
        $crypto = $catalogue->getExtensionFor('cryptography');
        self::assertSame(['Art. 9.4.b'], $crypto);

        // incident_management lists 7 articles — full Art. 17-23 spread.
        $incidents = $catalogue->getExtensionFor('incident_management');
        self::assertIsArray($incidents);
        self::assertCount(7, $incidents);
        self::assertSame('Art. 17', $incidents[0]);
        self::assertSame('Art. 23', $incidents[6]);

        // merged topics have no entry of their own
        self::assertNull($catalogue->getExtensionFor('network_security'));
        self::assertNull($catalogue->getExtensionFor('backup'));
    }

    #[Test]
    public function testGetExtensionForUnknownTopicReturnsNull(): void
    {
        $catalogue = new DoraExtensionCatalogue();

        // ISO topics that have no DORA equivalent — must return null,
        // never an empty list (so DocumentGenerator's `=== null` check
        // distinguishes "no extension" from "empty extension").
        self::assertNull($catalogue->getExtensionFor('compliance_review'));
        self::assertNull($catalogue->getExtensionFor('internal_audit_programme'));
        self::assertNull($catalogue->getExtensionFor('does_not_exist'));
        self::assertNull($catalogue->getExtensionFor(''));

        // Sanity: risk_appetite is intentionally NOT in the catalogue
        // (DORA §2.2 — standalone document, no Annex A anchor; covered
        // by the standalone `dora.ict_risk_tolerance` template).
        self::assertNull(
            $catalogue->getExtensionFor('risk_appetite'),
            'risk_appetite stays as a standalone DORA template, not an extension',
        );
    }
}
