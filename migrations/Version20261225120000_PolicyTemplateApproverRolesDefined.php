<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\PolicyWizard\PolicyApproverRoles;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Policy templates named roles the application does not define (an HR lead, a legal role, facilities, procurement,
 * OT lead, engineering, internal audit): nobody could hold them, so the stated sign-off never existed. Keeps the
 * defined roles of every template's approval chain and the CISO where none is left
 * ({@see PolicyApproverRoles::clean()}); the seed commands carry the same values. Data only, repeatable.
 */
final class Version20261225120000_PolicyTemplateApproverRolesDefined extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Policy template approval chains keep only roles the application defines';
    }

    public function up(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, approval_chain FROM policy_template WHERE approval_chain IS NOT NULL');
        foreach ($rows as $row) {
            $chain = json_decode((string) $row['approval_chain'], true);
            if (!\is_array($chain) || $chain === []) {
                continue;
            }
            $clean = PolicyApproverRoles::clean(array_values(array_filter($chain, 'is_string')));
            if ($clean !== $chain) {
                $this->addSql(
                    'UPDATE policy_template SET approval_chain = ? WHERE id = ?',
                    [json_encode($clean, JSON_THROW_ON_ERROR), $row['id']],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
    }
}
