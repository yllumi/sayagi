<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

use Illuminate\Database\Schema\Blueprint;
use support\Db;

/**
 * Keeps the physical table of a collection in sync with its field schema.
 *
 * All user columns are nullable: `required` is an application-level rule, so
 * ALTER TABLE never fails on existing rows and API input stays the single
 * source of truth for validation.
 */
final class TableSynchronizer
{
    public function __construct(private string $prefix = 'cms_')
    {
        if ($this->prefix === '') {
            $this->prefix = 'cms_';
        }
    }

    public function tableName(string $slug): string
    {
        return $this->prefix . $slug;
    }

    public function tableExists(string $table): bool
    {
        try {
            return Db::schema()->hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Apply the schema to the physical table.
     *
     * @param array{slug:string,table:string,timestamps?:bool,soft_delete?:bool} $collection
     * @param array<int,array<string,mixed>> $fields          Current canonical fields.
     * @param array<int,array<string,mixed>> $previousFields  Fields known before saving.
     * @param bool $adoptExisting  Skip DDL when the table is owned by a legacy plugin.
     * @return array{created:bool,skipped:bool,added:array,changed:array,dropped:array}
     */
    public function sync(
        array $collection,
        array $fields,
        array $previousFields = [],
        bool $confirmDrop = false,
        bool $adoptExisting = false
    ): array {
        $table  = (string) $collection['table'];
        $schema = Db::schema();
        $exists = $schema->hasTable($table);

        $previous = $this->indexByName($previousFields);
        $current  = $this->indexByName($fields);

        $added   = [];
        $changed = [];
        $dropped = [];

        foreach ($current as $name => $field) {
            if (!isset($previous[$name])) {
                $added[] = $name;
                continue;
            }
            if ($this->definition($previous[$name]) !== $this->definition($field)) {
                $changed[] = $name;
            }
        }

        foreach ($previous as $name => $field) {
            if (!isset($current[$name])) {
                $dropped[] = $name;
            }
        }

        $report = [
            'created' => false,
            'skipped' => false,
            'added'   => $added,
            'changed' => $changed,
            'dropped' => $dropped,
        ];

        // A legacy plugin table is never altered implicitly. The explicit
        // "sync" action passes $adoptExisting = false to add missing columns.
        if ($exists && $adoptExisting && !str_starts_with($table, $this->prefix)) {
            $report['skipped'] = true;
            return $report;
        }

        if ($dropped !== [] && !$confirmDrop) {
            throw new CmsValidationException(
                'Field berikut akan menghapus kolom database: ' . implode(', ', $dropped)
                . '. Konfirmasi penghapusan untuk melanjutkan.',
                ['fields' => implode(', ', $dropped)]
            );
        }

        if (!$exists) {
            $schema->create($table, function (Blueprint $blueprint) use ($collection, $fields, $table): void {
                $blueprint->increments('id');

                foreach ($fields as $field) {
                    $this->createColumn($blueprint, $field);
                }

                if (!empty($collection['timestamps'])) {
                    $blueprint->dateTime('created_at')->nullable();
                    $blueprint->dateTime('updated_at')->nullable();
                }

                if (!empty($collection['soft_delete'])) {
                    $blueprint->dateTime('deleted_at')->nullable();
                }

                foreach ($fields as $field) {
                    $this->createIndex($blueprint, $table, $field);
                }
            });

            $report['created'] = true;
            return $report;
        }

        $existingColumns = array_column($schema->getColumns($table), 'name');
        $existingIndexes = $schema->getIndexes($table);

        // Repair mode: a column may be missing physically while its metadata
        // already exists (manual DB change, interrupted DDL, restored dump).
        foreach (array_keys($current) as $name) {
            if (!in_array($name, $existingColumns, true) && !in_array($name, $added, true)) {
                $added[] = $name;
            }
        }

        $schema->table($table, function (Blueprint $blueprint) use (
            $table,
            $fields,
            $current,
            $added,
            $changed,
            $dropped,
            $collection,
            $existingColumns,
            $existingIndexes
        ): void {
            foreach ($added as $name) {
                $this->createColumn($blueprint, $current[$name]);
            }

            foreach ($changed as $name) {
                $this->modifyColumn($blueprint, $current[$name]);
            }

            if ($dropped !== []) {
                $blueprint->dropColumn($dropped);
            }

            if (!empty($collection['timestamps'])) {
                if (!in_array('created_at', $existingColumns, true)) {
                    $blueprint->dateTime('created_at')->nullable();
                }
                if (!in_array('updated_at', $existingColumns, true)) {
                    $blueprint->dateTime('updated_at')->nullable();
                }
            }

            if (!empty($collection['soft_delete']) && !in_array('deleted_at', $existingColumns, true)) {
                $blueprint->dateTime('deleted_at')->nullable();
            }

            $this->reconcileIndexes($blueprint, $table, $fields, $existingIndexes);
        });

        return $report;
    }

    /**
     * Drop the physical table. Callers must verify ownership first.
     */
    public function drop(string $table): void
    {
        Db::schema()->dropIfExists($table);
    }

    /**
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,array<string,mixed>>
     */
    private function indexByName(array $fields): array
    {
        $indexed = [];
        foreach ($fields as $field) {
            $name = (string) ($field['field'] ?? '');
            if ($name !== '') {
                $indexed[$name] = $field;
            }
        }

        return $indexed;
    }

    /**
     * Storage-relevant part of a field definition.
     *
     * @param array<string,mixed> $field
     * @return array<string,mixed>
     */
    private function definition(array $field): array
    {
        return [
            'db_type' => $field['db_type'] ?? 'string',
            'length'  => $field['length'] ?? null,
            'scale'   => $field['scale'] ?? null,
            'default' => $field['default'] ?? null,
        ];
    }

    /**
     * @param array<string,mixed> $field
     */
    private function createColumn(Blueprint $blueprint, array $field): void
    {
        $column = $this->makeColumn($blueprint, $field);
        $column->nullable();

        $default = $field['default'] ?? null;
        if ($default !== null && $default !== '' && !in_array($field['db_type'], ['text', 'longtext', 'json'], true)) {
            $column->default($this->castDefault($field, $default));
        }
    }

    /**
     * @param array<string,mixed> $field
     */
    private function modifyColumn(Blueprint $blueprint, array $field): void
    {
        $column = $this->makeColumn($blueprint, $field);
        $column->nullable();

        $default = $field['default'] ?? null;
        if ($default !== null && $default !== '' && !in_array($field['db_type'], ['text', 'longtext', 'json'], true)) {
            $column->default($this->castDefault($field, $default));
        } else {
            $column->default(null);
        }

        $column->change();
    }

    /**
     * @param array<string,mixed> $field
     */
    private function makeColumn(Blueprint $blueprint, array $field)
    {
        $name   = (string) $field['field'];
        $type   = (string) ($field['db_type'] ?? 'string');
        $length = isset($field['length']) ? (int) $field['length'] : null;
        $scale  = isset($field['scale']) ? (int) $field['scale'] : null;

        return match ($type) {
            'text'     => $blueprint->text($name),
            'longtext' => $blueprint->longText($name),
            'integer'  => $blueprint->integer($name),
            'bigint'   => $blueprint->bigInteger($name),
            'decimal'  => $blueprint->decimal($name, $length ?: 12, $scale ?? 2),
            'boolean'  => $blueprint->boolean($name),
            'date'     => $blueprint->date($name),
            'datetime' => $blueprint->dateTime($name),
            'time'     => $blueprint->time($name),
            'json'     => $blueprint->json($name),
            default    => $blueprint->string($name, $length ?: 255),
        };
    }

    /**
     * @param array<string,mixed> $field
     */
    private function castDefault(array $field, mixed $default): mixed
    {
        return match ($field['db_type']) {
            'integer', 'bigint' => (int) $default,
            'decimal'           => (float) $default,
            'boolean'           => in_array((string) $default, ['1', 'true', 'on', 'yes'], true) ? 1 : 0,
            default             => (string) $default,
        };
    }

    private function createIndex(Blueprint $blueprint, string $table, array $field): void
    {
        $column = (string) $field['field'];

        if (!empty($field['unique'])) {
            $blueprint->unique($column, $this->indexName($table, $column, 'unique'));
        } elseif (!empty($field['index'])) {
            $blueprint->index($column, $this->indexName($table, $column, 'index'));
        }
    }

    /**
     * @param array<int,array{name:string,columns:array,type:string,unique:bool,primary:bool}> $existingIndexes
     * @param array<int,array<string,mixed>> $fields
     */
    private function reconcileIndexes(Blueprint $blueprint, string $table, array $fields, array $existingIndexes): void
    {
        $byColumn = [];
        foreach ($existingIndexes as $index) {
            $columns = array_map('strtolower', (array) ($index['columns'] ?? []));
            if (count($columns) === 1) {
                $byColumn[$columns[0]] = $index;
            }
        }

        foreach ($fields as $field) {
            $column  = strtolower((string) $field['field']);
            $desired = !empty($field['unique']) ? 'unique' : (!empty($field['index']) ? 'index' : null);
            $current = $byColumn[$column] ?? null;

            if ($current !== null) {
                $isUnique = (bool) ($current['unique'] ?? false);
                $isWantedUnique = $desired === 'unique';
                if ($desired !== null && $isUnique === $isWantedUnique) {
                    continue;
                }

                $currentName = (string) ($current['name'] ?? '');
                $managed     = [
                    $this->indexName($table, $column, 'unique'),
                    $this->indexName($table, $column, 'index'),
                ];

                // Only drop indexes this synchronizer created; leave manually
                // added indexes untouched.
                if ($currentName !== '' && in_array($currentName, $managed, true)) {
                    $isUnique ? $blueprint->dropUnique($currentName) : $blueprint->dropIndex($currentName);
                } elseif ($desired === null) {
                    continue;
                }
            }

            if ($desired !== null) {
                $this->createIndex($blueprint, $table, $field);
            }
        }
    }

    private function indexName(string $table, string $column, string $suffix): string
    {
        $name = $table . '_' . $column . '_' . $suffix;

        return strlen($name) <= 60
            ? $name
            : substr($name, 0, 47) . '_' . substr(md5($name), 0, 12);
    }
}
