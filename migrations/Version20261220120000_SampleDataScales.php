<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220120000_SampleDataScales extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sample data: BIA impact from a 1-10 to the 1-5 scale, training types to the ones the form knows';
    }

    public function up(Schema $schema): void
    {
        // The form only offers 1-5; a value above 5 came from the sample data, whose rows use 1-10 throughout.
        $this->addSql('UPDATE business_process
            SET reputational_impact = CEIL(reputational_impact / 2),
                regulatory_impact = CEIL(regulatory_impact / 2),
                operational_impact = CEIL(operational_impact / 2)
            WHERE reputational_impact BETWEEN 6 AND 10
               OR regulatory_impact BETWEEN 6 AND 10
               OR operational_impact BETWEEN 6 AND 10');
        $this->addSql("UPDATE training SET training_type = 'emergency_drill' WHERE training_type = 'incident_drill'");
        $this->addSql("UPDATE training SET training_type = 'compliance' WHERE training_type = 'management_briefing'");
    }

    public function down(Schema $schema): void
    {
        $this->write('Data correction, not reverted.');
    }
}
