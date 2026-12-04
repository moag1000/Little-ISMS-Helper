<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\Compliance\DoraLevel2Rekey;
use App\Service\Compliance\DoraLevel2Renumbering;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA Level-2 catalogue, second wave, corrected against the primary texts (CDR 2024/1774 incl. Title III,
 * CDR 2025/1190, CDR 2024/1502, CIR 2024/2956 register templates). A row whose substance has a real article is renumbered IN PLACE (same
 * row id: fulfilments, evidence, controls and mappings stay attached). A row without a counterpart is kept
 * as LEGACY-<old id> when anything references it, else removed. New articles are inserted; the text of
 * every catalogue row is refreshed from the loader, so a fresh load and a migrated instance read alike.
 * Nothing here writes a fulfilment value. Second wave only (DoraLevel2Rekey::MAP_WAVE2); the first wave is
 * Version20261204010000.
 */
final class Version20261204020000_DoraLevel2ArticleNumbersWave2 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DORA Level-2 catalogue: second wave: 2024/1774, 2025/1190, 2024/1502, 2024/2956 (renumber in place, retire rows without article)';
    }

    public function up(Schema $schema): void
    {
        $plan = DoraLevel2Renumbering::plan($this->connection, $schema, DoraLevel2Rekey::MAP_WAVE2, 2);
        foreach ($plan['statements'] as [$sql, $params]) {
            $this->addSql($sql, $params);
        }
        foreach ($plan['notes'] as $note) {
            $this->write($note);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Catalogue correction: the old, partly invented article numbers are not restored.');
    }
}
