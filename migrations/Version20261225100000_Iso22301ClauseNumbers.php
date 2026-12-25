<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\Compliance\Iso22301Rekey;
use App\Service\Compliance\Iso22301Renumbering;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * ISO-22301 catalogue aligned with the clause outline of ISO 22301:2019 (8.2.3 Risk assessment, 8.3.2–8.3.5
 * strategies, selection, resources, implementation). A row whose substance has a clause is renumbered IN
 * PLACE (same row id: fulfilments, evidence, controls and mappings stay attached); old 8.2.3 "Time frames"
 * has no clause of its own and is kept as LEGACY-<old id> when referenced, else removed. Titles and texts
 * and the new clause 8.3.2 follow from the post-update step iso22301_catalogue. No fulfilment value is written.
 */
final class Version20261225100000_Iso22301ClauseNumbers extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'ISO 22301 catalogue: clause numbers of the 2019 edition (renumber in place, retire the time-frame row)';
    }

    public function up(Schema $schema): void
    {
        $plan = Iso22301Renumbering::plan($this->connection, $schema, Iso22301Rekey::MAP);
        foreach ($plan['statements'] as [$sql, $params]) {
            $this->addSql($sql, $params);
        }
        foreach ($plan['notes'] as $note) {
            $this->write($note);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Catalogue correction: the old clause numbers are not restored.');
    }
}
