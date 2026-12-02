<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

use support\Db;

/**
 * Generic entry storage used by both the panel CRUD and the REST API.
 *
 * The collection schema drives joins, validation, casting and soft deletes,
 * so every collection behaves consistently without generated model classes.
 */
final class EntryRepository
{
    private const FILTER_OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'like', 'in', 'not_in', 'null', 'not_null'];

    /**
     * @param array<string,mixed> $options page, per_page, search, filter, sort, dir,
     *                                     fields, expand, include_deleted, api
     * @return array{rows:array,total:int,filtered:int,page:int,per_page:int,pages:int}
     */
    public function paginate(array $collection, array $options = []): array
    {
        $table   = (string) $collection['table'];
        $api     = (bool) ($options['api'] ?? false);
        $page    = max(1, (int) ($options['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($options['per_page'] ?? 10)));
        $offset  = ($page - 1) * $perPage;

        $query = $this->baseQuery($collection, $options);

        $this->applyFilters($collection, $query, $options);
        $this->applySearch($collection, $query, (string) ($options['search'] ?? $options['q'] ?? ''));
        $this->applySort($collection, $query, (string) ($options['sort'] ?? ''), (string) ($options['dir'] ?? ''));

        $total    = $this->countRows($collection, !empty($options['include_deleted']));
        $filtered = (int) (clone $query)->count($table . '.id');

        $rows = (clone $query)
            ->skip($offset)
            ->take($perPage)
            ->get();

        $formatted = [];
        foreach ($rows as $row) {
            $formatted[] = $this->formatRow($collection, (array) $row, $api);
        }

        if ($api) {
            $formatted = $this->expand($collection, $formatted, $this->toStringArray($options['expand'] ?? []));
            $formatted = $this->selectFields($formatted, $this->toStringArray($options['fields'] ?? []));
        }

        return [
            'rows'     => $formatted,
            'total'    => $total,
            'filtered' => $filtered,
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => (int) ceil($filtered / $perPage),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(array $collection, int $id, bool $includeDeleted = false, bool $api = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $table = (string) $collection['table'];
        $query = $this->baseQuery($collection, ['include_deleted' => $includeDeleted]);
        $row   = $query->where($table . '.id', $id)->first();

        return $row ? $this->formatRow($collection, (array) $row, $api) : null;
    }

    /**
     * @return array<string,mixed>
     */
    public function create(array $collection, array $input): array
    {
        $table = (string) $collection['table'];
        $data  = $this->normalize($collection, $input);

        if (!empty($collection['timestamps'])) {
            $now = date('Y-m-d H:i:s');
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
        }

        $id = (int) Db::table($table)->insertGetId($data);

        return $this->find($collection, $id) ?? [];
    }

    /**
     * @return array<string,mixed>
     */
    public function update(array $collection, int $id, array $input, bool $partial = false): array
    {
        $existing = $this->find($collection, $id, true);
        if ($existing === null) {
            throw new CmsValidationException('Data tidak ditemukan.');
        }

        $table = (string) $collection['table'];
        $data  = $this->normalize($collection, $input, $id, $partial);

        if (!empty($collection['timestamps'])) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        if ($data !== []) {
            Db::table($table)->where('id', $id)->update($data);
        }

        return $this->find($collection, $id) ?? [];
    }

    public function delete(array $collection, int $id, bool $force = false): bool
    {
        $existing = $this->find($collection, $id, true);
        if ($existing === null) {
            return false;
        }

        $table = (string) $collection['table'];

        if (!empty($collection['soft_delete']) && !$force) {
            return Db::table($table)->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]) > 0;
        }

        return Db::table($table)->where('id', $id)->delete() > 0;
    }

    /**
     * Validate and cast a write payload against the collection schema.
     *
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public function normalize(array $collection, array $raw, ?int $ignoreId = null, bool $partial = false): array
    {
        $errors = [];
        $data   = [];

        foreach ($collection['fields'] as $field) {
            $name    = (string) $field['field'];
            $present = array_key_exists($name, $raw);

            if ($partial && !$present) {
                continue;
            }

            if (!$this->showifMatches($field, $raw)) {
                $data[$name] = null;
                continue;
            }

            $value = $raw[$name] ?? null;

            if ($value === null || $value === '') {
                if ($field['default'] !== null && $field['default'] !== '') {
                    $value = $field['default'];
                } else {
                    if (!empty($field['required'])) {
                        $errors[$name] = ($field['label'] ?: $name) . ' wajib diisi.';
                    }
                    $data[$name] = $this->emptyValue($field);
                    continue;
                }
            }

            $cast = $this->castValue($collection, $field, $value, $errors);
            if ($cast === false) {
                continue;
            }

            $castValue = $cast['value'];

            if ($this->isEmpty($castValue) && !empty($field['required'])) {
                $errors[$name] = ($field['label'] ?: $name) . ' wajib diisi.';
                continue;
            }

            if (!empty($field['unique']) && !$this->isEmpty($castValue)) {
                $table = (string) $collection['table'];
                $query = Db::table($table)->where($name, $castValue);
                if ($ignoreId !== null) {
                    $query->where('id', '!=', $ignoreId);
                }
                if ($query->exists()) {
                    $errors[$name] = ($field['label'] ?: $name) . ' sudah digunakan.';
                    continue;
                }
            }

            $data[$name] = $castValue;
        }

        if ($errors !== []) {
            throw new CmsValidationException('Validasi gagal.', $errors);
        }

        return $data;
    }

    /**
     * Find one entry and apply `expand` / `fields` selection for the API.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>|null
     */
    public function findForApi(array $collection, int $id, array $options = []): ?array
    {
        $row = $this->find($collection, $id, !empty($options['include_deleted']), true);
        if ($row === null) {
            return null;
        }

        $rows = $this->expand($collection, [$row], $this->toStringArray($options['expand'] ?? []));
        $rows = $this->selectFields($rows, $this->toStringArray($options['fields'] ?? []));

        return $rows[0] ?? null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function formatRow(array $collection, array $row, bool $api = false): array
    {
        if (array_key_exists('id', $row)) {
            $row['id'] = (int) $row['id'];
        }

        foreach ($collection['fields'] as $field) {
            $name = (string) $field['field'];
            if (!array_key_exists($name, $row)) {
                continue;
            }

            $value  = $row[$name];
            $dbType = (string) $field['db_type'];

            if ($api) {
                $row[$name] = match ($dbType) {
                    'boolean'          => $value === null ? null : (bool) $value,
                    'integer', 'bigint'=> $value === null ? null : (int) $value,
                    'decimal'          => $value === null ? null : (float) $value,
                    'json'             => $this->decodeJson($value),
                    default            => $value,
                };

                if ($field['type'] === 'checkbox') {
                    $row[$name] = $value === null || $value === ''
                        ? []
                        : array_values(array_filter(array_map('trim', explode(',', (string) $value)), static fn ($v) => $v !== ''));
                }
            } elseif ($dbType === 'boolean') {
                $row[$name] = $value === null ? null : (string) (int) (bool) $value;
            }
        }

        return $row;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param string[] $expand
     * @return array<int,array<string,mixed>>
     */
    private function expand(array $collection, array $rows, array $expand): array
    {
        if ($rows === [] || $expand === []) {
            return $rows;
        }

        foreach ($collection['fields'] as $field) {
            $name = (string) $field['field'];
            if (empty($field['relation']) || !in_array($name, $expand, true) || !array_key_exists($name, $rows[0])) {
                continue;
            }

            $relation = $field['relation'];
            $table    = (string) ($relation['table'] ?? '');
            $key      = (string) ($relation['value'] ?? 'id');

            $ids = [];
            foreach ($rows as $row) {
                $value = $row[$name] ?? null;
                if ($value !== null && $value !== '') {
                    $ids[(string) $value] = $value;
                }
            }

            $related = [];
            if ($table !== '' && $ids !== []) {
                try {
                    foreach (Db::table($table)->whereIn($key, array_values($ids))->get() as $item) {
                        $item = (array) $item;
                        $related[(string) ($item[$key] ?? '')] = $this->castRelated($item);
                    }
                } catch (\Throwable $e) {
                    $related = [];
                }
            }

            foreach ($rows as &$row) {
                $value = $row[$name] ?? null;
                $row[$name] = $value === null || $value === '' ? null : ($related[(string) $value] ?? null);
            }
            unset($row);
        }

        return $rows;
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private function castRelated(array $item): array
    {
        if (isset($item['id'])) {
            $item['id'] = (int) $item['id'];
        }

        return $item;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param string[] $fields
     * @return array<int,array<string,mixed>>
     */
    private function selectFields(array $rows, array $fields): array
    {
        if ($fields === [] || in_array('*', $fields, true)) {
            return $rows;
        }

        $fields[] = 'id';
        $fields   = array_values(array_unique($fields));

        $selected = [];
        foreach ($rows as $row) {
            $out = [];
            foreach ($fields as $field) {
                if (array_key_exists($field, $row)) {
                    $out[$field] = $row[$field];
                }
                if (array_key_exists($field . '_display', $row)) {
                    $out[$field . '_display'] = $row[$field . '_display'];
                }
            }
            $selected[] = $out;
        }

        return $selected;
    }

    /**
     * @param array<string,mixed> $options
     */
    private function baseQuery(array $collection, array $options = [])
    {
        $table = (string) $collection['table'];
        $query = Db::table($table)->select($table . '.*');

        foreach ($collection['fields'] as $field) {
            if (empty($field['relation']['table'])) {
                continue;
            }

            $relation = $field['relation'];
            $alias    = 'rel_' . $field['field'];

            $query->leftJoin(
                $relation['table'] . ' as ' . $alias,
                $table . '.' . $field['field'],
                '=',
                $alias . '.' . ($relation['value'] ?? 'id')
            );
            $query->addSelect($alias . '.' . $relation['display'] . ' as ' . $field['field'] . '_display');
        }

        if (!empty($collection['soft_delete']) && empty($options['include_deleted'])) {
            $query->whereNull($table . '.deleted_at');
        }

        return $query;
    }

    private function countRows(array $collection, bool $includeDeleted = false): int
    {
        try {
            $query = Db::table((string) $collection['table']);

            if (!empty($collection['soft_delete']) && !$includeDeleted) {
                $query->whereNull('deleted_at');
            }

            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param array<string,mixed> $options
     */
    private function applyFilters(array $collection, $query, array $options): void
    {
        $filters = $options['filter'] ?? [];
        if (!is_array($filters)) {
            return;
        }

        $table = (string) $collection['table'];
        $allowed = array_merge(['id', 'created_at', 'updated_at', 'deleted_at'], array_column($collection['fields'], 'field'));

        foreach ($filters as $field => $value) {
            if (!in_array($field, $allowed, true)) {
                continue;
            }

            $column = $table . '.' . $field;
            $operator = 'eq';
            $operand  = $value;

            if (is_array($value)) {
                $operator = (string) array_key_first($value);
                $operand  = $value[$operator];
                if (!in_array($operator, self::FILTER_OPERATORS, true)) {
                    continue;
                }
            }

            match ($operator) {
                'eq'       => $query->where($column, '=', $operand),
                'neq'      => $query->where($column, '!=', $operand),
                'gt'       => $query->where($column, '>', $operand),
                'gte'      => $query->where($column, '>=', $operand),
                'lt'       => $query->where($column, '<', $operand),
                'lte'      => $query->where($column, '<=', $operand),
                'like'     => $query->where($column, 'like', '%' . $operand . '%'),
                'in'       => $query->whereIn($column, $this->toArray($operand)),
                'not_in'   => $query->whereNotIn($column, $this->toArray($operand)),
                'null'     => $query->whereNull($column),
                'not_null' => $query->whereNotNull($column),
                default    => null,
            };
        }
    }

    private function applySearch(array $collection, $query, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }

        $table = (string) $collection['table'];
        $columns = [];

        foreach ($collection['fields'] as $field) {
            if (!empty($field['searchable'])) {
                $columns[] = [$table . '.' . $field['field'], $field];
            }
        }

        if ($columns === []) {
            foreach ($collection['fields'] as $field) {
                if (in_array($field['type'], ['text', 'email', 'textarea', 'mask', 'number'], true)) {
                    $columns[] = [$table . '.' . $field['field'], $field];
                }
            }
        }

        if ($columns === []) {
            return;
        }

        $query->where(function ($builder) use ($columns, $search): void {
            foreach ($columns as $index => [$column, $field]) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $builder->{$method}($column, 'like', '%' . $search . '%');

                if (!empty($field['relation']['table'])) {
                    $alias = 'rel_' . $field['field'];
                    $builder->orWhere($alias . '.' . $field['relation']['display'], 'like', '%' . $search . '%');
                }
            }
        });
    }

    private function applySort(array $collection, $query, string $sort, string $dir): void
    {
        $table = (string) $collection['table'];

        if ($sort === '') {
            $sort = (string) ($collection['sort_field'] ?? 'id');
            $dir  = (string) ($collection['sort_dir'] ?? 'desc');
        }

        $descending = strtolower($dir) === 'desc';
        if (str_starts_with($sort, '-')) {
            $descending = true;
            $sort = substr($sort, 1);
        } elseif (str_starts_with($sort, '+')) {
            $descending = false;
            $sort = substr($sort, 1);
        }

        $column = null;

        if (in_array($sort, ['id', 'created_at', 'updated_at'], true)) {
            $column = $table . '.' . $sort;
        } else {
            foreach ($collection['fields'] as $field) {
                if ($field['field'] !== $sort) {
                    continue;
                }
                if (!empty($field['relation']['table'])) {
                    $column = 'rel_' . $field['field'] . '.' . $field['relation']['display'];
                } else {
                    $column = $table . '.' . $field['field'];
                }
                break;
            }
        }

        if ($column === null) {
            $column = $table . '.id';
            $descending = true;
        }

        $query->orderBy($column, $descending ? 'desc' : 'asc');

        if ($column !== $table . '.id') {
            $query->orderBy($table . '.id', 'desc');
        }
    }

    /**
     * @param array<string,mixed> $field
     * @param array<string,mixed> $raw
     * @return array{value:mixed}|false
     */
    private function castValue(array $collection, array $field, mixed $value, array &$errors): array|false
    {
        $name = (string) $field['field'];
        $type = (string) $field['type'];

        if ($type === 'checkbox') {
            $values = is_array($value) ? $value : array_filter(array_map('trim', explode(',', (string) $value)), static fn ($v) => $v !== '');
            $values = array_values(array_map('strval', $values));

            foreach ($values as $item) {
                if ($field['options'] !== [] && !array_key_exists($item, $field['options'])) {
                    $errors[$name] = 'Nilai ' . ($field['label'] ?: $name) . ' tidak valid.';
                    return false;
                }
            }

            return ['value' => implode(',', $values)];
        }

        if (!empty($field['relation'])) {
            $relation = $field['relation'];
            $table    = (string) ($relation['table'] ?? '');
            $key      = (string) ($relation['value'] ?? 'id');

            try {
                $exists = $table !== '' && Db::table($table)->where($key, $value)->exists();
            } catch (\Throwable $e) {
                $exists = false;
            }

            if (!$exists) {
                $errors[$name] = ($field['label'] ?: $name) . ' merujuk ke data yang tidak ditemukan.';
                return false;
            }

            return ['value' => is_numeric($value) ? (int) $value : (string) $value];
        }

        if ($field['db_type'] === 'boolean' || $type === 'switch') {
            $bool = is_bool($value)
                ? $value
                : in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes', 'ya'], true);

            return ['value' => $bool ? 1 : 0];
        }

        if ($field['db_type'] === 'integer' || $field['db_type'] === 'bigint') {
            if (!is_numeric($value)) {
                $errors[$name] = ($field['label'] ?: $name) . ' harus berupa angka.';
                return false;
            }
            return ['value' => (int) $value];
        }

        if ($field['db_type'] === 'decimal') {
            if (!is_numeric($value)) {
                $errors[$name] = ($field['label'] ?: $name) . ' harus berupa angka.';
                return false;
            }
            return ['value' => (float) $value];
        }

        if ($field['db_type'] === 'date') {
            $normalized = $this->normalizeDate((string) $value);
            if ($normalized === null) {
                $errors[$name] = ($field['label'] ?: $name) . ' harus berupa tanggal yang valid.';
                return false;
            }
            return ['value' => $normalized];
        }

        if ($field['db_type'] === 'datetime') {
            $normalized = $this->normalizeDateTime((string) $value);
            if ($normalized === null) {
                $errors[$name] = ($field['label'] ?: $name) . ' harus berupa tanggal & waktu yang valid.';
                return false;
            }
            return ['value' => $normalized];
        }

        if ($field['db_type'] === 'json') {
            if (is_array($value)) {
                return ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)];
            }
            $decoded = json_decode((string) $value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors[$name] = ($field['label'] ?: $name) . ' harus berupa JSON yang valid.';
                return false;
            }
            return ['value' => (string) $value];
        }

        if ($field['options'] !== [] && in_array($type, ['select', 'radio'], true) && !array_key_exists((string) $value, $field['options'])) {
            $errors[$name] = 'Nilai ' . ($field['label'] ?: $name) . ' tidak valid.';
            return false;
        }

        if ($type === 'email' && filter_var((string) $value, FILTER_VALIDATE_EMAIL) === false) {
            $errors[$name] = 'Format email tidak valid.';
            return false;
        }

        $value = (string) $value;
        if ($field['db_type'] === 'string' && !empty($field['length']) && mb_strlen($value) > (int) $field['length']) {
            $errors[$name] = ($field['label'] ?: $name) . ' maksimal ' . (int) $field['length'] . ' karakter.';
            return false;
        }

        return ['value' => $type === 'textarea' || $type === 'code' ? $value : trim($value)];
    }

    /**
     * @param array<string,mixed> $field
     */
    private function emptyValue(array $field): mixed
    {
        return match ($field['db_type']) {
            'boolean' => 0,
            'json'    => null,
            default   => null,
        };
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || (is_array($value) && $value === []);
    }

    private function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        // ISO-8601 input from JavaScript clients.
        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    private function normalizeDateTime(string $value): ?string
    {
        $value = trim($value);
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'd/m/Y H:i:s', 'd/m/Y H:i'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }

    /**
     * @param array<string,mixed> $field
     * @param array<string,mixed> $raw
     */
    private function showifMatches(array $field, array $raw): bool
    {
        $showif = $field['showif'] ?? null;
        if ($showif === null || $showif === '' || $showif === []) {
            return true;
        }

        $condition = $this->parseShowif($showif);
        if ($condition === null) {
            return true;
        }

        $actual  = (string) ($raw[$condition['field']] ?? '');
        $allowed = $condition['allowed'];

        return match ($condition['operator']) {
            'in'    => in_array($actual, $allowed, true),
            '=='    => $actual == $allowed[0],
            '!='    => $actual != $allowed[0],
            '>'     => $actual >  $allowed[0],
            '<'     => $actual <  $allowed[0],
            '>='    => $actual >= $allowed[0],
            '<='    => $actual <= $allowed[0],
            default => in_array($actual, $allowed, true),
        };
    }

    /**
     * @return array{field:string,operator:string,allowed:array}|null
     */
    private function parseShowif(mixed $showif): ?array
    {
        if (is_array($showif)) {
            if (isset($showif['field'])) {
                return [
                    'field'    => (string) ($showif['field'] ?? ''),
                    'operator' => (string) ($showif['operator'] ?? '=='),
                    'allowed'  => [(string) ($showif['value'] ?? '')],
                ];
            }

            $fieldName = (string) array_key_first($showif);
            if ($fieldName === '') {
                return null;
            }

            return [
                'field'    => $fieldName,
                'operator' => 'in',
                'allowed'  => array_values((array) $showif[$fieldName]),
            ];
        }

        if (is_string($showif) && preg_match('/^(\w+)\s*(==|!=|>=|<=|>|<)\s*(.+)$/', trim($showif), $matches)) {
            return ['field' => $matches[1], 'operator' => $matches[2], 'allowed' => [trim($matches[3])]];
        }

        return null;
    }

    /**
     * @return string[]
     */
    private function toStringArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), static fn ($v) => $v !== ''));
        }

        if (is_string($value) && trim($value) !== '') {
            return array_values(array_filter(array_map('trim', explode(',', $value)), static fn ($v) => $v !== ''));
        }

        return [];
    }

    /**
     * @return array<int,mixed>
     */
    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), static fn ($v) => $v !== ''));
    }

    private function decodeJson(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
