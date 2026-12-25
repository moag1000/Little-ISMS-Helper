<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;

/**
 * Plans the in-place renumbering of the ISO-22301 catalogue rows ({@see Iso22301Rekey::MAP}). Used by the
 * catalogue migration only: it reads, it returns the statements, the migration queues them. Same rules as
 * {@see DoraLevel2Renumbering}: a moving row is parked first and given its final id afterwards (no clash
 * on the unique key framework + requirement id); a row without clause becomes LEGACY-<old id> when
 * anything points at it, else it is removed. No fulfilment value is written. Titles and texts follow from
 * the post-update catalogue refresh.
 */
final class Iso22301Renumbering
{
    /**
     * @param array<string, string|null> $map
     *
     * @return array{statements: list<array{string, list<mixed>}>, notes: list<string>}
     */
    public static function plan(Connection $connection, Schema $schema, array $map): array
    {
        $framework = $connection->fetchOne("SELECT id FROM compliance_framework WHERE code = 'ISO-22301'");
        if ($framework === false) {
            return ['statements' => [], 'notes' => []];
        }
        /** @var array<string, int> $existing requirement_id => row id */
        $existing = [];
        foreach ($connection->fetchAllAssociative(
            'SELECT id, requirement_id FROM compliance_requirement WHERE framework_id = ?',
            [(int) $framework],
        ) as $row) {
            $existing[(string) $row['requirement_id']] = (int) $row['id'];
        }
        $statements = [];
        $notes = [];
        $references = self::referencingColumns($schema);

        $leaving = [];
        foreach ($map as $old => $new) {
            if (isset($existing[$old]) && $old !== $new) {
                $leaving[$old] = true;
            }
        }

        $moves = [];
        foreach ($map as $old => $new) {
            if (!isset($existing[$old]) || $old === $new) {
                continue;
            }
            $id = $existing[$old];
            if ($new !== null && isset($existing[$new]) && !isset($leaving[$new]) && $existing[$new] !== $id) {
                $new = null; // target held by a row that stays: retire the old one instead of colliding
            }
            if ($new === null) {
                if (self::isReferenced($connection, $id, $references)) {
                    $description = (string) $connection->fetchOne('SELECT description FROM compliance_requirement WHERE id = ?', [$id]);
                    $statements[] = [
                        'UPDATE compliance_requirement SET requirement_id = ?, category = ?, priority = ?, description = ? WHERE id = ?',
                        [
                            Iso22301Rekey::legacyId($old),
                            Iso22301Rekey::LEGACY_CATEGORY,
                            'low',
                            "ENTFALLEN: Diese Klausel gibt es in ISO 22301:2019 so nicht (Katalogkorrektur 2026-12). Zeile bleibt, weil Erfüllung, Nachweis oder Zuordnung daran hängt.\n" . $description,
                            $id,
                        ],
                    ];
                    $notes[] = sprintf('ISO 22301: %s retained as %s (still referenced)', $old, Iso22301Rekey::legacyId($old));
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
        foreach ($moves as $id => $new) {
            $statements[] = ['UPDATE compliance_requirement SET requirement_id = ? WHERE id = ?', [$new, $id]];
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
