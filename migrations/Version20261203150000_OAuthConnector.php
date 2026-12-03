<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * O1: OAuth for the assistant connection (MCP) — clients, authorization codes and the
 * columns that tie an API token to its OAuth grant (refresh token as hash, rotation flag).
 */
final class Version20261203150000_OAuthConnector extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth connector for MCP: oauth_clients, oauth_authorization_codes, api_tokens grant columns';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS oauth_clients (
            id INT AUTO_INCREMENT NOT NULL,
            client_id VARCHAR(32) NOT NULL,
            name VARCHAR(100) NOT NULL,
            redirect_uris JSON NOT NULL,
            created_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            UNIQUE INDEX UNIQ_OAUTH_CLIENT_ID (client_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE IF NOT EXISTS oauth_authorization_codes (
            id INT AUTO_INCREMENT NOT NULL,
            client_id INT NOT NULL,
            user_id INT NOT NULL,
            tenant_id INT NOT NULL,
            code_hash VARCHAR(64) NOT NULL,
            redirect_uri VARCHAR(255) NOT NULL,
            code_challenge VARCHAR(64) NOT NULL,
            can_write TINYINT(1) DEFAULT 0 NOT NULL,
            grant_id VARCHAR(32) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            UNIQUE INDEX UNIQ_OAUTH_CODE_HASH (code_hash),
            INDEX IDX_OAUTH_CODE_CLIENT (client_id),
            INDEX IDX_OAUTH_CODE_USER (user_id),
            INDEX IDX_OAUTH_CODE_TENANT (tenant_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_OAUTH_CODE_CLIENT FOREIGN KEY (client_id) REFERENCES oauth_clients (id) ON DELETE CASCADE,
            CONSTRAINT FK_OAUTH_CODE_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT FK_OAUTH_CODE_TENANT FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        if (!$schema->getTable('api_tokens')->hasColumn('grant_id')) {
            $this->addSql('ALTER TABLE api_tokens
                ADD oauth_client_id INT DEFAULT NULL,
                ADD grant_id VARCHAR(32) DEFAULT NULL,
                ADD refresh_hash VARCHAR(64) DEFAULT NULL,
                ADD refresh_expires_at DATETIME DEFAULT NULL,
                ADD refresh_consumed TINYINT(1) DEFAULT 0 NOT NULL');
            $this->addSql('ALTER TABLE api_tokens ADD CONSTRAINT FK_API_TOKENS_OAUTH_CLIENT FOREIGN KEY (oauth_client_id) REFERENCES oauth_clients (id) ON DELETE CASCADE');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_API_TOKENS_REFRESH ON api_tokens (refresh_hash)');
            $this->addSql('CREATE INDEX idx_api_tokens_grant ON api_tokens (grant_id)');
            $this->addSql('CREATE INDEX IDX_API_TOKENS_OAUTH_CLIENT ON api_tokens (oauth_client_id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_tokens DROP FOREIGN KEY FK_API_TOKENS_OAUTH_CLIENT');
        $this->addSql('ALTER TABLE api_tokens DROP INDEX UNIQ_API_TOKENS_REFRESH, DROP INDEX idx_api_tokens_grant, DROP INDEX IDX_API_TOKENS_OAUTH_CLIENT, DROP COLUMN oauth_client_id, DROP COLUMN grant_id, DROP COLUMN refresh_hash, DROP COLUMN refresh_expires_at, DROP COLUMN refresh_consumed');
        $this->addSql('DROP TABLE oauth_authorization_codes');
        $this->addSql('DROP TABLE oauth_clients');
    }
}
