<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S37b (T18): the tokens of the supplier-questionnaire link and the Trust-Center link are
 * stored as SHA-256 hashes, not in clear text. Existing links keep working — the page
 * hashes the token from the URL and finds the same row. The Trust-Center link gets an
 * expiry (365 days from this migration; an admin extends it on the settings page).
 *
 * Both columns are VARCHAR(64) already; a SHA-256 in hex is 64 characters.
 */
final class Version20261203123000_PublicTokensHashed extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hash supplier questionnaire and Trust-Center link tokens; Trust-Center token expiry';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $tenant = $schema->getTable('tenant');
        if ($tenant->hasColumn('public_posture_token_expires_at')) {
            return; // already migrated (a re-run must not hash the hashes)
        }

        if ($schema->hasTable('supplier_questionnaire')) {
            foreach ($this->connection->fetchAllAssociative('SELECT id, public_token FROM supplier_questionnaire') as $row) {
                $this->addSql(
                    'UPDATE supplier_questionnaire SET public_token = ? WHERE id = ?',
                    [hash('sha256', (string) $row['public_token']), $row['id']],
                );
            }
        }

        $this->addSql('ALTER TABLE tenant ADD public_posture_token_expires_at DATETIME DEFAULT NULL');
        foreach ($this->connection->fetchAllAssociative('SELECT id, public_posture_token FROM tenant WHERE public_posture_token IS NOT NULL') as $row) {
            $this->addSql(
                'UPDATE tenant SET public_posture_token = ?, public_posture_token_expires_at = ? WHERE id = ?',
                [
                    hash('sha256', (string) $row['public_posture_token']),
                    (new \DateTimeImmutable('+365 days'))->format('Y-m-d H:i:s'),
                    $row['id'],
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Hashes cannot be turned back into tokens: the links stop working and must be sent again.
        $this->addSql('ALTER TABLE tenant DROP public_posture_token_expires_at');
    }
}
