<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;

/**
 * Plans the in-place renumbering of the DORA Level-2 rows for one catalogue-correction wave
 * ({@see DoraLevel2Rekey::MAP} = wave 1, {@see DoraLevel2Rekey::MAP_WAVE2} = wave 2). Used only by the
 * two catalogue migrations; it reads, it returns the statements, the migration queues them.
 *
 * A row that changes its id is parked first and given its final id afterwards (no clash on the unique
 * key framework + requirement id). A row whose substance has no real article becomes LEGACY-<old id>
 * when anything points at it, else it is removed. A target id held by a row that stays put (a catalogue
 * loaded before the migration ran) is not overwritten: the old row is retired like a row without article.
 * No fulfilment value is written here.
 */
final class DoraLevel2Renumbering
{
    /**
     * @param array<string, string|null> $map
     *
     * @return array{statements: list<array{string, list<mixed>}>, notes: list<string>}
     */
    public static function plan(Connection $connection, Schema $schema, array $map, int $wave): array
    {
        $statements = [];
        $notes = [];
        $framework = $connection->fetchOne("SELECT id FROM compliance_framework WHERE code = 'DORA'");
        if ($framework === false) {
            return ['statements' => [], 'notes' => []];
        }
        $framework = (int) $framework;
        /** @var array<string, int> $existing requirement_id => row id */
        $existing = [];
        foreach ($connection->fetchAllAssociative(
            'SELECT id, requirement_id FROM compliance_requirement WHERE framework_id = ?',
            [$framework],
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
            return ['statements' => [], 'notes' => []]; // Level-2 never loaded: a fresh load carries the corrected ids
        }
        $references = self::referencingColumns($schema);

        // Which old ids really leave their id (moved or retired)? Only their targets are free.
        $leaving = [];
        foreach ($map as $old => $new) {
            if (isset($existing[$old]) && $old !== $new) {
                $leaving[$old] = true;
            }
        }

        // Phase 1: park every row that changes its id (frees the target ids, no unique clash).
        $moves = [];
        foreach ($map as $old => $new) {
            if (!isset($existing[$old]) || $old === $new) {
                continue;
            }
            $id = $existing[$old];
            if ($new !== null && isset($existing[$new]) && !isset($leaving[$new]) && $existing[$new] !== $id) {
                $new = null; // target already taken by a row that stays: retire the old one instead of colliding
            }
            if ($new === null) {
                if (self::isReferenced($connection, $id, $references)) {
                    $description = (string) $connection->fetchOne('SELECT description FROM compliance_requirement WHERE id = ?', [$id]);
                    $statements[] = [
                        'UPDATE compliance_requirement SET requirement_id = ?, category = ?, priority = ?, description = ? WHERE id = ?',
                        [
                            DoraLevel2Rekey::legacyId($old),
                            DoraLevel2Rekey::LEGACY_CATEGORY,
                            'low',
                            "ENTFALLEN: Dieser Artikel steht so nicht im Rechtsakt (Katalogkorrektur 2026-12). Zeile bleibt, weil Erfüllung, Nachweis oder Zuordnung daran hängt.\n" . $description,
                            $id,
                        ],
                    ];
                    $notes[] = sprintf('DORA Level-2: %s retained as %s (still referenced)', $old, DoraLevel2Rekey::legacyId($old));
                } else {
                    $statements[] = ['DELETE FROM compliance_requirement WHERE id = ?', [$id]];
                }
                unset($existing[$old]);
                continue;
            }
            $statements[] = ['UPDATE compliance_requirement SET requirement_id = ? WHERE id = ?', ['TMP-' . $id, $id]];
            $moves[$id] = $new;
            unset($existing[$old]);
        }
        // Phase 2: park -> real article id.
        foreach ($moves as $id => $new) {
            $statements[] = ['UPDATE compliance_requirement SET requirement_id = ? WHERE id = ?', [$new, $id]];
            $existing[$new] = $id;
        }

        // Phase 3: text of every catalogue row of this wave from the loader; missing articles are inserted.
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach (DoraRtsItsCatalogueLoader::blocks() as $blockName => $block) {
            if (($block['wave'] ?? 1) !== $wave) {
                continue;
            }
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
                    $statements[] = [
                        'UPDATE compliance_requirement SET title = ?, description = ?, category = ?, priority = ?, updated_at = ? WHERE id = ?',
                        [mb_substr($title, 0, 250), $description, $block['category'], $priority, $now, $existing[$reqId]],
                    ];
                } else {
                    $statements[] = [
                        'INSERT INTO compliance_requirement (framework_id, requirement_id, title, description, category, priority, requirement_type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [$framework, $reqId, mb_substr($title, 0, 250), $description, $block['category'], $priority, 'detailed', $now],
                    ];
                }
            }
        }

        return ['statements' => $statements, 'notes' => $notes];
    }

    /**
     * @return list<array{string, string}> table and column of every foreign key that points at compliance_requirement
     */
    private static function referencingColumns(Schema $schema): array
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
    private static function isReferenced(Connection $connection, int $id, array $references): bool
    {
        foreach ($references as [$table, $column]) {
            $n = $connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column), [$id]);
            if ((int) $n > 0) {
                return true;
            }
        }

        return false;
    }
}
