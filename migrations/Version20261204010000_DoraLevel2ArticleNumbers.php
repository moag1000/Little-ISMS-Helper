<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\Compliance\DoraLevel2Rekey;
use App\Service\Compliance\DoraLevel2Renumbering;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA Level-2 catalogue corrected against EUR-Lex (articles of 2024/1772, 2025/301, 2025/302, 2025/532,
 * 2025/295, 2024/1773, 2024/1505). A row whose substance has a real article is renumbered IN PLACE (same
 * row id: fulfilments, evidence, controls and mappings stay attached). A row without a counterpart is kept
 * as LEGACY-<old id> when anything references it, else removed. New articles are inserted; the text of
 * every catalogue row is refreshed from the loader, so a fresh load and a migrated instance read alike.
 * Nothing here writes a fulfilment value. First wave only (DoraLevel2Rekey::MAP); the second wave is
 * Version20261204020000.
 */
final class Version20261204010000_DoraLevel2ArticleNumbers extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DORA Level-2 catalogue: real article numbers (renumber in place, retire rows without article)';
    }

    public function up(Schema $schema): void
    {
        $plan = DoraLevel2Renumbering::plan($this->connection, $schema, DoraLevel2Rekey::MAP, 1);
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
