<?php

declare(strict_types=1);

namespace App\Service\Authority;

use App\Exception\Io\IoException;

/**
 * Tables, columns and closed lists of the DORA register of information, from the
 * EBA taxonomy (see config/dora_roi/SOURCE.md). One reader for the package writer
 * and every check, so a code is never typed twice.
 */
final class DoraRoiCodeLists
{
    /** DORA module version of the taxonomy the lists come from. */
    public const string MODULE_VERSION = '1.1.0';

    /** Framework code and module version as written into the package file name. */
    public const string PACKAGE_MODULE_CODE = 'DORA010100';

    /** @var array<string, list<string>>|null table => ordered column codes */
    private ?array $columns = null;

    /** @var array<string, array<string, array<string, string>>>|null table => column => code => label */
    private ?array $values = null;

    /** @var array<string, array{primary: list<string>, references: list<array{columns: list<string>, target: string}>}>|null */
    private ?array $keys = null;

    public function __construct(private readonly string $directory)
    {
    }

    /** @return list<string> template ids in taxonomy order, e.g. B_01.01 */
    public function tables(): array
    {
        return array_keys($this->columns());
    }

    /** @return list<string> */
    public function columnsOf(string $table): array
    {
        return $this->columns()[$table] ?? throw new \App\Exception\InvalidArgument\InvalidArgumentException('Unknown DORA template ' . $table, 'table');
    }

    public function isAllowed(string $table, string $column, string $code): bool
    {
        return isset($this->values()[$table][$column][$code]);
    }

    /** @return array<string, string> code => English label (empty when the column is not a closed list) */
    public function allowedValues(string $table, string $column): array
    {
        return $this->values()[$table][$column] ?? [];
    }

    /**
     * The primary key of a template (columns whose cells may never be empty or repeated) and its references to other
     * templates: the columns of this template point at the primary key of the target, in order (taxonomy `tc:keys`).
     *
     * @return array{primary: list<string>, references: list<array{columns: list<string>, target: string}>}
     */
    public function keys(string $table): array
    {
        if ($this->keys === null) {
            $this->keys = [];
            foreach ($this->read('keys.csv') as $row) {
                $references = [];
                foreach (array_filter(explode(';', $row['references'])) as $reference) {
                    [$columns, $target] = explode('>', $reference);
                    $references[] = ['columns' => explode('+', $columns), 'target' => $target];
                }
                $this->keys[$row['table']] = ['primary' => array_values(array_filter(explode(' ', $row['primary_key']))), 'references' => $references];
            }
        }

        return $this->keys[$table] ?? throw new \App\Exception\InvalidArgument\InvalidArgumentException('Unknown DORA template ' . $table, 'table');
    }

    /** @return array<string, list<string>> */
    private function columns(): array
    {
        if ($this->columns === null) {
            $this->columns = [];
            foreach ($this->read('columns.csv') as $row) {
                $this->columns[$row['table']][] = $row['column'];
            }
        }

        return $this->columns;
    }

    /** @return array<string, array<string, array<string, string>>> */
    private function values(): array
    {
        if ($this->values === null) {
            $this->values = [];
            foreach ($this->read('allowed_values.csv') as $row) {
                $this->values[$row['table']][$row['column']][$row['code']] = $row['value_label_en'];
            }
        }

        return $this->values;
    }

    /** @return list<array<string, string>> */
    private function read(string $file): array
    {
        $handle = fopen($this->directory . '/' . $file, 'rb');
        if ($handle === false) {
            throw new IoException('DORA code list missing: ' . $file);
        }
        $rows = [];
        $header = fgetcsv($handle, escape: '');
        while ($header !== false && ($cells = fgetcsv($handle, escape: '')) !== false) {
            if (count($cells) === count($header)) {
                /** @var array<string, string> $row */
                $row = array_combine($header, array_map('strval', $cells));
                $rows[] = $row;
            }
        }
        fclose($handle);

        return $rows;
    }
}
