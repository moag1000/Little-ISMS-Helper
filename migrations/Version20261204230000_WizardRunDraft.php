<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Policy wizard: unvalidated draft of the step forms ("Als Entwurf sichern"), raw JSON per step. */
final class Version20261204230000_WizardRunDraft extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'wizard_run.draft: raw form values per wizard step, saved without validation';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('wizard_run');
        if (!$table->hasColumn('draft')) {
            $table->addColumn('draft', 'json', ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('wizard_run');
        if ($table->hasColumn('draft')) {
            $table->dropColumn('draft');
        }
    }
}
