<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * NIS2 Art. 21(2) d, f, g and h were seeded with the controls of other letters (#1711): vulnerability handling
 * counted as supply chain cover, cryptography as training cover. The seed command now uses the directive's letters.
 *
 * Only the wrong pairs the old seed created itself are touched (verified_by = the command). A wrong pair that is
 * still untouched is deleted. A wrong pair somebody worked on (manual percentage, review note, reviewer) or that a
 * derivation already used (fulfillment_inheritance_log, ON DELETE RESTRICT) is not deleted but set to `deprecated`:
 * derivations only use approved or published pairs, and the hand work and the evidence stay readable (#1718).
 * The right pairs are added by the post-update run (or the seed, see UPGRADE.md) and start as drafts.
 * Safe to run again: a second run finds nothing to delete and deprecating twice changes nothing.
 */
final class Version20261227050000_NisTwoLettersWrongMappings extends AbstractMigration
{
    /** @var array<string, list<string>> source requirement => target controls the old seed put there */
    public const WRONG_PAIRS = [
        'NIS2-21.2.d' => ['A.8.8', 'A.8.9'],
        'NIS2-21.2.f' => ['A.6.3', 'A.8.7'],
        'NIS2-21.2.g' => ['A.8.24'],
        'NIS2-21.2.h' => ['A.6.1', 'A.6.2', 'A.6.4', 'A.6.5', 'A.6.6'],
    ];

    public function getDescription(): string
    {
        return 'NIS2 Art. 21(2) d/f/g/h: remove seeded mappings that belong to other letters';
    }

    public function up(Schema $schema): void
    {
        $worked = "(manual_percentage IS NOT NULL OR review_notes IS NOT NULL OR reviewed_by IS NOT NULL
                    OR EXISTS (SELECT 1 FROM fulfillment_inheritance_log l WHERE l.derived_from_mapping_id = compliance_mapping.id))";
        foreach (self::WRONG_PAIRS as $source => $targets) {
            foreach ($targets as $target) {
                $pair = "verified_by = 'app:seed-nis2-iso27001-mappings'
                       AND source_requirement_id IN (
                           SELECT r.id FROM compliance_requirement r
                           JOIN compliance_framework f ON f.id = r.framework_id
                           WHERE f.code = 'NIS2' AND r.requirement_id = ?)
                       AND target_requirement_id IN (
                           SELECT r.id FROM compliance_requirement r
                           JOIN compliance_framework f ON f.id = r.framework_id
                           WHERE f.code = 'ISO27001' AND r.requirement_id = ?)";
                $this->addSql("UPDATE compliance_mapping SET lifecycle_state = 'deprecated' WHERE $pair AND $worked", [$source, $target]);
                $this->addSql("DELETE FROM compliance_mapping WHERE $pair AND NOT $worked", [$source, $target]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // The wrong pairs are not restored; the seed command writes the right ones.
    }
}
