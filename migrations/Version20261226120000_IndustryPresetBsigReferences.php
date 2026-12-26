<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The sector presets (Energie, öffentliche Verwaltung) name § 8a / § 8b BSIG as regulatory reference. Both were
 * replaced by §§ 30, 31 (measures) and § 32 (reporting) BSIG in the NIS2 implementation act; the seed command carries
 * the same values. Data only, repeatable.
 */
final class Version20261226120000_IndustryPresetBsigReferences extends AbstractMigration
{
    private const array REPLACE = [
        'BSIG § 8a / § 8b' => 'BSIG §§ 30, 31, 32',
        'BSIG § 8a' => 'BSIG §§ 30, 31',
    ];

    public function getDescription(): string
    {
        return 'Industry presets: regulatory reference BSIG § 8a/8b becomes §§ 30, 31, 32';
    }

    public function up(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, regulatory_references FROM industry_preset_bundle WHERE regulatory_references IS NOT NULL');
        foreach ($rows as $row) {
            $refs = json_decode((string) $row['regulatory_references'], true);
            if (!\is_array($refs)) {
                continue;
            }
            $new = array_map(static fn ($r) => \is_string($r) ? strtr($r, self::REPLACE) : $r, $refs);
            if ($new !== $refs) {
                $this->addSql(
                    'UPDATE industry_preset_bundle SET regulatory_references = ? WHERE id = ?',
                    [$this->asJsonArray($new), $row['id']],
                );
            }
        }
    }

    /** Same text MariaDB's JSON_ARRAY() writes (", " between items, no escaped slashes or umlauts), as the first migration stored it. */
    private function asJsonArray(array $items): string
    {
        return '[' . implode(', ', array_map(static fn ($i): string => json_encode($i, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $items)) . ']';
    }

    public function down(Schema $schema): void
    {
    }
}
