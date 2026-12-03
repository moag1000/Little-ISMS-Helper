<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S41: absolute age of an OAuth grant. `grant_started_at` is carried over at every refresh; grants made before
 * this migration start with the creation of their oldest token still on file.
 */
final class Version20261203210000_OAuthGrantAge extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth grants: grant_started_at on api_tokens (absolute grant age)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('api_tokens')->hasColumn('grant_started_at')) {
            $this->addSql('ALTER TABLE api_tokens ADD grant_started_at DATETIME DEFAULT NULL');
        }
        $this->addSql('UPDATE api_tokens t SET t.grant_started_at = (SELECT MIN(o.created_at) FROM (SELECT grant_id, created_at FROM api_tokens WHERE grant_id IS NOT NULL) o WHERE o.grant_id = t.grant_id) WHERE t.grant_id IS NOT NULL AND t.grant_started_at IS NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_tokens DROP COLUMN grant_started_at');
    }
}
