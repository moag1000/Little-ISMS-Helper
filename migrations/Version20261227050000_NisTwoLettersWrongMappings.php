<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * NIS2 Art. 21(2) d, f, g and h were seeded with the controls of other letters (#1711): vulnerability handling
 * counted as supply chain cover, cryptography as training cover. The seed command now uses the directive's letters.
 *
 * This removes only the wrong pairs the old seed created itself (verified_by = the command). A pair someone
 * changed by hand carries another verified_by and stays. The right pairs come back with the next run of the seed
 * ("Zuordnungen anlegen" in the compliance area, or app:seed-nis2-iso27001-mappings); see UPGRADE.md.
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
        foreach (self::WRONG_PAIRS as $source => $targets) {
            foreach ($targets as $target) {
                $this->addSql(
                    "DELETE FROM compliance_mapping
                     WHERE verified_by = 'app:seed-nis2-iso27001-mappings'
                       AND source_requirement_id IN (
                           SELECT r.id FROM compliance_requirement r
                           JOIN compliance_framework f ON f.id = r.framework_id
                           WHERE f.code = 'NIS2' AND r.requirement_id = ?)
                       AND target_requirement_id IN (
                           SELECT r.id FROM compliance_requirement r
                           JOIN compliance_framework f ON f.id = r.framework_id
                           WHERE f.code = 'ISO27001' AND r.requirement_id = ?)",
                    [$source, $target],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        // The wrong pairs are not restored; the seed command writes the right ones.
    }
}
