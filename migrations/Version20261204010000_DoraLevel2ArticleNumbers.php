<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\Compliance\DoraLevel2Rekey;
use App\Service\Compliance\DoraRtsItsCatalogueLoader;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA Level-2 catalogue corrected against EUR-Lex (articles of 2024/1772, 2025/301, 2025/302, 2025/532,
 * 2025/295, 2024/1773, 2024/1505). A row whose substance has a real article is renumbered IN PLACE (same
 * row id: fulfilments, evidence, controls and mappings stay attached). A row without a counterpart is kept
 * as LEGACY-<old id> when anything references it, else removed. New articles are inserted; the text of
 * every catalogue row is refreshed from the loader, so a fresh load and a migrated instance read alike.
 * Nothing here writes a fulfilment value.
 */
final class Version20261204010000_DoraLevel2ArticleNumbers extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DORA Level-2 catalogue: real article numbers (renumber in place, retire rows without article)';
    }

    public function up(Schema $schema): void
    {
        $fw = $this->connection->fetchOne("SELECT id FROM compliance_framework WHERE code = 'DORA'");
        if ($fw === false) {
            return;
        }
        $fw = (int) $fw;
        /** @var array<string, int> $existing requirement_id => row id */
        $existing = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, requirement_id FROM compliance_requirement WHERE framework_id = ?',
            [$fw],
        ) as $row) {
            $existing[(string) $row['requirement_id']] = (int) $row['id'];
        }
        $hasLevel2 = false;
        foreach (array_keys($existing) as $rid) {
            if (str_starts_with($rid, 'RTS-') || str_starts_with($rid, 'ITS-') || str_starts_with($rid, 'CDR-')) {
                $hasLevel2 = true;
                break;
            }
        }
        if (!$hasLevel2) {
            return; // Level-2 never loaded: a fresh load already carries the corrected ids
        }
        $references = $this->referencingColumns($schema);

        // Phase 1: park every row that changes its id (frees the target ids, no unique clash).
        $moves = [];
        foreach (DoraLevel2Rekey::MAP as $old => $new) {
            if (!isset($existing[$old]) || $old === $new) {
                continue;
            }
            $id = $existing[$old];
            if ($new === null) {
                if ($this->isReferenced($id, $references)) {
                    $description = (string) $this->connection->fetchOne('SELECT description FROM compliance_requirement WHERE id = ?', [$id]);
                    $this->addSql(
                        'UPDATE compliance_requirement SET requirement_id = ?, category = ?, priority = ?, description = ? WHERE id = ?',
                        [
                            DoraLevel2Rekey::legacyId($old),
                            DoraLevel2Rekey::LEGACY_CATEGORY,
                            'low',
                            "ENTFALLEN: Dieser Artikel steht so nicht im Rechtsakt (Katalogkorrektur 2026-12). Zeile bleibt, weil Erfüllung, Nachweis oder Zuordnung daran hängt.\n" . $description,
                            $id,
                        ],
                    );
                    $this->write(sprintf('DORA Level-2: %s retained as %s (still referenced)', $old, DoraLevel2Rekey::legacyId($old)));
                } else {
                    $this->addSql('DELETE FROM compliance_requirement WHERE id = ?', [$id]);
                }
                unset($existing[$old]);
                continue;
            }
            $this->addSql('UPDATE compliance_requirement SET requirement_id = ? WHERE id = ?', ['TMP-' . $id, $id]);
            $moves[$id] = $new;
            unset($existing[$old]);
        }
        // Phase 2: park -> real article id.
        foreach ($moves as $id => $new) {
            $this->addSql('UPDATE compliance_requirement SET requirement_id = ? WHERE id = ?', [$new, $id]);
            $existing[$new] = $id;
        }

        // Phase 3: text of every catalogue row from the loader; missing articles are inserted.
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach (DoraRtsItsCatalogueLoader::blocks() as $blockName => $block) {
            foreach ($block['items'] as $reqId => $item) {
                $reqId = (string) $reqId;
                $title = is_string($item) ? $item : $item['title'];
                $priority = is_array($item) ? ($item['priority'] ?? $block['priority'] ?? 'high') : ($block['priority'] ?? 'high');
                $description = DoraRtsItsCatalogueLoader::describe(
                    $reqId,
                    $title,
                    $blockName,
                    $block,
                    is_array($item) ? ($item['rationale'] ?? null) : null,
                    is_array($item) && ($item['unsure'] ?? false),
                );
                if (isset($existing[$reqId])) {
                    $this->addSql(
                        'UPDATE compliance_requirement SET title = ?, description = ?, category = ?, priority = ?, updated_at = ? WHERE id = ?',
                        [mb_substr($title, 0, 250), $description, $block['category'], $priority, $now, $existing[$reqId]],
                    );
                } else {
                    $this->addSql(
                        'INSERT INTO compliance_requirement (framework_id, requirement_id, title, description, category, priority, requirement_type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [$fw, $reqId, mb_substr($title, 0, 250), $description, $block['category'], $priority, 'detailed', $now],
                    );
                }
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Catalogue correction: the old, partly invented article numbers are not restored.');
    }

    /**
     * @return list<array{string, string}> table and column of every foreign key that points at compliance_requirement
     */
    private function referencingColumns(Schema $schema): array
    {
        $out = [];
        foreach ($schema->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            foreach ($table->getForeignKeys() as $fk) {
                if ($fk->getReferencedTableName()->getUnqualifiedName()->getValue() !== 'compliance_requirement') {
                    continue;
                }
                foreach ($fk->getReferencingColumnNames() as $col) {
                    $out[] = [$name, $col->getIdentifier()->getValue()];
                }
            }
        }

        return $out;
    }

    /**
     * @param list<array{string, string}> $references
     */
    private function isReferenced(int $id, array $references): bool
    {
        foreach ($references as [$table, $column]) {
            $n = $this->connection->fetchOne(
                sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column),
                [$id],
            );
            if ((int) $n > 0) {
                return true;
            }
        }

        return false;
    }
}
