<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

use support\Cache;
use support\Db;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads, validates and persists CMS collections.
 *
 * Database collections are the primary source. Legacy YAML schemas
 * (plugin/{name}/panel/entry/{slug}.yml) are still discovered and remain
 * usable in the panel until they are imported into the database.
 */
final class CollectionManager
{
    public const FORM_TYPES = [
        'text', 'textarea', 'email', 'number', 'select', 'radio', 'checkbox',
        'switch', 'date', 'color', 'image', 'mask', 'code', 'relation',
    ];

    public const DB_TYPES = [
        'string', 'text', 'longtext', 'integer', 'bigint', 'decimal',
        'boolean', 'date', 'datetime', 'time', 'json',
    ];

    public const RESERVED_SLUGS = [
        'api', 'openapi', 'uploads', 'upload', 'schema', 'fields', 'collections',
        'apikey', 'apidoc', 'cms', 'panel', 'entry', 'data', 'delete', 'create',
    ];

    public const RESERVED_FIELDS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    private string $prefix;

    public function __construct()
    {
        $prefix = (string) config('plugin.yllumi.sayagi.app.cms.table_prefix', 'cms_');
        $this->prefix = $prefix !== '' ? $prefix : 'cms_';
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public static function defaultDbType(string $type): string
    {
        return match ($type) {
            'textarea', 'code'   => 'text',
            'number'             => 'integer',
            'switch'             => 'boolean',
            'date'               => 'date',
            'relation'           => 'integer',
            default              => 'string',
        };
    }

    public static function collectionPrivilege(string $slug, string $action): string
    {
        return 'cms.' . $slug . '.' . $action;
    }

    /**
     * Every collection known to the panel: database first, then YAML schemas
     * whose slug is not managed in the database yet.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(bool $includeYaml = true): array
    {
        $collections = $this->dbCollections();

        if ($includeYaml) {
            $known = array_column($collections, 'slug');
            foreach ($this->yamlCollections() as $yaml) {
                if (!in_array($yaml['slug'], $known, true)) {
                    $collections[] = $yaml;
                }
            }
        }

        usort($collections, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $collections;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function dbCollections(): array
    {
        try {
            $rows = Db::table(panelTable('cms_collections'))
                ->orderBy('name')
                ->get();
        } catch (\Throwable $e) {
            return [];
        }

        $collections = [];
        foreach ($rows as $row) {
            $collections[] = $this->hydrate($row);
        }

        return $collections;
    }

    public function find(string $slug): ?array
    {
        return $this->findDbCollection($slug) ?? $this->findYamlCollection($slug);
    }

    public function findDbCollection(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }

        try {
            $row = Db::table(panelTable('cms_collections'))->where('slug', $slug)->first();
        } catch (\Throwable $e) {
            return null;
        }

        return $row ? $this->hydrate($row) : null;
    }

    public function findYamlCollection(string $slug): ?array
    {
        foreach ($this->yamlCollections() as $collection) {
            if ($collection['slug'] === $slug) {
                return $collection;
            }
        }

        return null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function yamlCollections(): array
    {
        $collections = [];

        foreach (glob(base_path('plugin/*/panel/entry/*.yml')) ?: [] as $file) {
            try {
                $parsed = Yaml::parseFile($file);
                if (!is_array($parsed)) {
                    continue;
                }
                $collections[] = $this->canonicalizeYaml($parsed, $file, basename($file, '.yml'));
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $collections;
    }

    /**
     * Convert a legacy YAML schema into the canonical in-memory shape.
     *
     * @param array<string,mixed> $yaml
     * @return array<string,mixed>
     */
    public function canonicalizeYaml(array $yaml, ?string $file = null, ?string $fallbackSlug = null): array
    {
        $slug = strtolower(trim((string) ($yaml['slug'] ?? $fallbackSlug ?? '')));

        if ($slug === '') {
            throw new CmsValidationException('Schema YAML tidak memiliki slug.');
        }

        $table = trim((string) ($yaml['table'] ?? ''));
        if ($table === '') {
            throw new CmsValidationException("Schema '{$slug}' tidak memiliki nama tabel.");
        }

        $rawFields = $yaml['fields'] ?? [];
        if (!is_array($rawFields) || $rawFields === []) {
            throw new CmsValidationException("Schema '{$slug}' tidak memiliki field.");
        }

        $fields = [];
        foreach (array_values($rawFields) as $index => $rawField) {
            if (!is_array($rawField)) {
                continue;
            }
            $fields[] = $this->canonicalizeField($rawField, $index);
        }

        return [
            'id'             => null,
            'name'           => (string) ($yaml['name'] ?? ucfirst($slug)),
            'slug'           => $slug,
            'table'          => $table,
            'description'    => (string) ($yaml['description'] ?? ''),
            'icon'           => (string) ($yaml['icon'] ?? 'bi bi-collection'),
            'source'         => 'yaml',
            'schema_file'    => $file,
            'is_api_enabled' => !empty($yaml['api']),
            'soft_delete'    => !empty($yaml['soft_delete']),
            'timestamps'     => !array_key_exists('timestamps', $yaml) || !empty($yaml['timestamps']),
            'show_in_menu'   => !array_key_exists('show_in_menu', $yaml) || !empty($yaml['show_in_menu']),
            'sort_field'     => (string) ($yaml['sort_field'] ?? 'id'),
            'sort_dir'       => strtolower((string) ($yaml['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
            'schema_version' => 0,
            'fields'         => $fields,
        ];
    }

    public function entriesCount(array $collection): int
    {
        $table = (string) ($collection['table'] ?? '');
        if ($table === '') {
            return 0;
        }

        try {
            return (int) Db::table($table)->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Validate and normalise a schema-builder payload.
     *
     * @param array<string,mixed> $payload
     * @param array<string,mixed>|null $existing
     * @return array<string,mixed>
     */
    public function validate(array $payload, ?array $existing = null, bool $adoptExisting = false): array
    {
        $errors = [];

        $slug = strtolower(trim((string) ($payload['slug'] ?? '')));
        if ($slug === '') {
            $errors['slug'] = 'Slug wajib diisi.';
        } elseif (!preg_match('/^[a-z][a-z0-9_]{1,40}$/', $slug)) {
            $errors['slug'] = 'Slug harus diawali huruf dan hanya berisi huruf kecil, angka, atau garis bawah (2-41 karakter).';
        } elseif (in_array($slug, self::RESERVED_SLUGS, true)) {
            $errors['slug'] = "Slug '{$slug}' dicadangkan oleh sistem.";
        }

        if ($existing !== null && ($existing['source'] ?? 'db') === 'db' && $existing['slug'] !== $slug) {
            $errors['slug'] = 'Slug collection tidak dapat diubah setelah dibuat.';
        }

        if ($existing === null && $this->findDbCollection($slug) !== null) {
            $errors['slug'] = "Slug '{$slug}' sudah digunakan.";
        }

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Nama collection wajib diisi.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Nama collection maksimal 100 karakter.';
        }

        $table = $this->resolveTable($payload, $slug, $existing, $adoptExisting, $errors);

        $fields = $this->validateFields($payload['fields'] ?? [], $errors);

        $sortField = (string) ($payload['sort_field'] ?? ($existing['sort_field'] ?? 'id'));
        $fieldNames = array_column($fields, 'field');
        if ($sortField !== 'id' && !in_array($sortField, $fieldNames, true)
            && !in_array($sortField, ['created_at', 'updated_at'], true)) {
            $sortField = 'id';
        }

        if ($errors !== []) {
            throw new CmsValidationException('Schema tidak valid.', $errors);
        }

        return [
            'id'             => $existing['id'] ?? null,
            'name'           => $name,
            'slug'           => $slug,
            'table'          => $table,
            'description'    => (string) ($payload['description'] ?? ''),
            'icon'           => (string) ($payload['icon'] ?? 'bi bi-collection'),
            'source'         => 'db',
            'schema_file'    => $sourceCollection['schema_file'] ?? null,
            'is_api_enabled' => $this->bool($payload['is_api_enabled'] ?? $payload['api'] ?? true),
            'soft_delete'    => $this->bool($payload['soft_delete'] ?? true),
            'timestamps'     => $this->bool($payload['timestamps'] ?? $payload['timestamps_enabled'] ?? true),
            'show_in_menu'   => $this->bool($payload['show_in_menu'] ?? ($existing['show_in_menu'] ?? true)),
            'sort_field'     => $sortField,
            'sort_dir'       => strtolower((string) ($payload['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc',
            'schema_version' => (int) ($existing['schema_version'] ?? 0),
            'fields'         => $fields,
        ];
    }

    /**
     * Validate, synchronise the physical table and persist the schema.
     *
     * @return array{collection:array<string,mixed>,ddl:array<string,mixed>}
     */
    public function save(array $payload, bool $confirmDrop = false, bool $adoptExisting = false): array
    {
        $originalSlug = strtolower(trim((string) ($payload['original_slug'] ?? '')));
        $slug         = strtolower(trim((string) ($payload['slug'] ?? '')));

        $existing = $originalSlug !== ''
            ? $this->findDbCollection($originalSlug)
            : $this->findDbCollection($slug);

        $yaml = $existing === null ? $this->findYamlCollection($slug) : null;
        if ($existing === null && $yaml !== null) {
            $adoptExisting = true;
        }

        $sourceCollection = $existing ?? $yaml;
        $collection = $this->validate($payload, $sourceCollection, $adoptExisting);

        $previousFields = $existing['fields'] ?? ($yaml['fields'] ?? []);

        $synchronizer = new TableSynchronizer($this->prefix);
        $ddl = $synchronizer->sync(
            $collection,
            $collection['fields'],
            $previousFields,
            $confirmDrop,
            $adoptExisting
        );

        $now = date('Y-m-d H:i:s');
        $row = [
            'name'               => $collection['name'],
            'slug'               => $collection['slug'],
            'table_name'         => $collection['table'],
            'description'        => $collection['description'],
            'icon'               => $collection['icon'],
            'source'             => 'db',
            'schema_file'        => $collection['schema_file'],
            'is_api_enabled'     => $collection['is_api_enabled'] ? 1 : 0,
            'soft_delete'        => $collection['soft_delete'] ? 1 : 0,
            'timestamps_enabled' => $collection['timestamps'] ? 1 : 0,
            'show_in_menu'       => $collection['show_in_menu'] ? 1 : 0,
            'sort_field'         => $collection['sort_field'],
            'sort_dir'           => $collection['sort_dir'],
            'schema_version'     => $collection['schema_version'] + 1,
            'updated_at'         => $now,
        ];

        $collectionId = $collection['id'];
        if ($collectionId) {
            Db::table(panelTable('cms_collections'))->where('id', $collectionId)->update($row);
        } else {
            $row['created_at'] = $now;
            $collectionId = (int) Db::table(panelTable('cms_collections'))->insertGetId($row);
        }

        Db::table(panelTable('cms_fields'))->where('collection_id', $collectionId)->delete();

        $fieldRows = [];
        foreach ($collection['fields'] as $field) {
            $fieldRows[] = [
                'collection_id' => $collectionId,
                'field'         => $field['field'],
                'label'         => $field['label'],
                'type'          => $field['type'],
                'db_type'       => $field['db_type'],
                'length'        => $field['length'],
                'scale'         => $field['scale'],
                'is_required'   => $field['required'] ? 1 : 0,
                'is_unique'     => $field['unique'] ? 1 : 0,
                'is_index'      => $field['index'] ? 1 : 0,
                'default_value' => $field['default'],
                'options'       => $field['options'] === [] ? null : json_encode($field['options'], JSON_UNESCAPED_UNICODE),
                'relation'      => $field['relation'] === null ? null : json_encode($field['relation'], JSON_UNESCAPED_UNICODE),
                'showif'        => $field['showif'] === null ? null : json_encode($field['showif'], JSON_UNESCAPED_UNICODE),
                'placeholder'   => $field['placeholder'],
                'description'   => $field['description'],
                'searchable'    => $field['searchable'] ? 1 : 0,
                'table_display' => $field['table_display'] ? 1 : 0,
                'sort_order'    => $field['sort_order'],
                'created_at'    => $now,
            ];
        }

        if ($fieldRows !== []) {
            Db::table(panelTable('cms_fields'))->insert($fieldRows);
        }

        $this->forgetPrivilegeCaches();

        return [
            'collection' => $this->findDbCollection($collection['slug']),
            'ddl'        => $ddl,
        ];
    }

    /**
     * Re-apply the stored schema to the physical table (repair missing columns).
     *
     * @return array<string,mixed>
     */
    public function sync(string $slug): array
    {
        $collection = $this->findDbCollection($slug);
        if ($collection === null) {
            throw new CmsValidationException("Collection '{$slug}' tidak ditemukan.");
        }

        $synchronizer = new TableSynchronizer($this->prefix);

        return $synchronizer->sync(
            $collection,
            $collection['fields'],
            $collection['fields'],
            true,
            false
        );
    }

    public function delete(string $slug): void
    {
        $collection = $this->findDbCollection($slug);
        if ($collection === null) {
            if ($this->findYamlCollection($slug) !== null) {
                throw new CmsValidationException('Collection dari schema YAML tidak dapat dihapus lewat panel.');
            }
            throw new CmsValidationException("Collection '{$slug}' tidak ditemukan.");
        }

        $table = (string) $collection['table'];
        if (str_starts_with($table, $this->prefix)) {
            (new TableSynchronizer($this->prefix))->drop($table);
        }

        Db::table(panelTable('cms_fields'))->where('collection_id', $collection['id'])->delete();
        Db::table(panelTable('cms_collections'))->where('id', $collection['id'])->delete();
        Db::table(panelTable('role_privileges'))->where('feature', 'cms.' . $slug)->delete();

        $this->forgetPrivilegeCaches();
    }

    /**
     * Import a YAML schema into the database. The YAML file itself is left
     * untouched so projects keep their source of truth in version control.
     *
     * @return array{collection:array<string,mixed>,ddl:array<string,mixed>}
     */
    public function importYaml(string $yaml, bool $overwrite = false, bool $confirmDrop = false): array
    {
        try {
            $parsed = Yaml::parse($yaml);
        } catch (\Throwable $e) {
            throw new CmsValidationException('YAML tidak valid: ' . $e->getMessage());
        }

        if (!is_array($parsed)) {
            throw new CmsValidationException('YAML harus berupa mapping.');
        }

        $slug = strtolower(trim((string) ($parsed['slug'] ?? '')));
        if ($slug === '') {
            throw new CmsValidationException('YAML harus memiliki key "slug".');
        }

        if (!$overwrite && $this->findDbCollection($slug) !== null) {
            throw new CmsValidationException("Collection '{$slug}' sudah ada. Aktifkan overwrite untuk menimpa.");
        }

        $payload = $parsed;
        $payload['slug'] = $slug;

        return $this->save($payload, $confirmDrop, true);
    }

    public function exportYaml(string $slug): string
    {
        $collection = $this->findDbCollection($slug) ?? $this->findYamlCollection($slug);
        if ($collection === null) {
            throw new CmsValidationException("Collection '{$slug}' tidak ditemukan.");
        }

        $data = [
            'name'        => $collection['name'],
            'slug'        => $collection['slug'],
            'table'       => $collection['table'],
            'description' => $collection['description'],
            'api'         => (bool) $collection['is_api_enabled'],
            'soft_delete' => (bool) $collection['soft_delete'],
            'timestamps'  => (bool) $collection['timestamps'],
            'show_in_menu' => (bool) $collection['show_in_menu'],
            'fields'      => [],
        ];

        foreach ($collection['fields'] as $field) {
            $row = [
                'field'         => $field['field'],
                'label'         => $field['label'],
                'type'          => $field['type'],
                'db_type'       => $field['db_type'],
                'required'      => (bool) $field['required'],
                'searchable'    => (bool) $field['searchable'],
                'table_display' => (bool) $field['table_display'],
            ];

            foreach ([
                'length'      => $field['length'],
                'scale'       => $field['scale'],
                'default'     => $field['default'],
                'placeholder' => $field['placeholder'],
                'description' => $field['description'],
                'options'     => $field['options'] === [] ? null : $field['options'],
                'relation'    => $field['relation'],
                'showif'      => $field['showif'],
            ] as $key => $value) {
                if ($value !== null && $value !== '') {
                    $row[$key] = $value;
                }
            }

            if ($field['unique']) {
                $row['unique'] = true;
            }
            if ($field['index']) {
                $row['index'] = true;
            }

            $data['fields'][] = $row;
        }

        return Yaml::dump($data, 8, 2);
    }

    /**
     * Per-collection privileges for the role editor.
     *
     * @return array<string,array<string,string>>
     */
    public static function dynamicPrivileges(): array
    {
        try {
            $collections = (new self())->all();
        } catch (\Throwable $e) {
            return [];
        }

        $privileges = [];
        foreach ($collections as $collection) {
            $feature = 'cms.' . $collection['slug'];
            $privileges[$feature] = [
                'read'   => 'Read ' . $collection['name'] . ' entries',
                'write'  => 'Create or update ' . $collection['name'] . ' entries',
                'delete' => 'Delete ' . $collection['name'] . ' entries',
            ];
        }

        return $privileges;
    }

    /**
     * Clear cached role privileges so new collections take effect immediately.
     */
    public function forgetPrivilegeCaches(): void
    {
        try {
            $roles = Db::table(panelTable('roles'))->pluck('id');
            foreach ($roles as $roleId) {
                Cache::delete('role_privileges.' . $roleId);
            }
        } catch (\Throwable $e) {
            // Cache backend unavailable: privileges will refresh on TTL.
        }
    }

    /**
     * @param object $row
     * @return array<string,mixed>
     */
    private function hydrate(object $row): array
    {
        $fields = [];
        try {
            $rows = Db::table(panelTable('cms_fields'))
                ->where('collection_id', (int) $row->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            foreach ($rows as $index => $fieldRow) {
                $fields[] = $this->canonicalizeStoredField($fieldRow, $index);
            }
        } catch (\Throwable $e) {
            $fields = [];
        }

        return [
            'id'             => (int) $row->id,
            'name'           => (string) $row->name,
            'slug'           => (string) $row->slug,
            'table'          => (string) $row->table_name,
            'description'    => (string) ($row->description ?? ''),
            'icon'           => (string) ($row->icon ?? 'bi bi-collection'),
            'source'         => 'db',
            'schema_file'    => $row->schema_file ?? null,
            'is_api_enabled' => (bool) $row->is_api_enabled,
            'soft_delete'    => (bool) $row->soft_delete,
            'timestamps'     => (bool) $row->timestamps_enabled,
            'show_in_menu'   => (bool) ($row->show_in_menu ?? true),
            'sort_field'     => (string) ($row->sort_field ?? 'id'),
            'sort_dir'       => (string) ($row->sort_dir ?? 'desc'),
            'schema_version' => (int) ($row->schema_version ?? 1),
            'fields'         => $fields,
        ];
    }

    /**
     * @param object $row
     * @return array<string,mixed>
     */
    private function canonicalizeStoredField(object $row, int $order): array
    {
        return $this->canonicalizeField([
            'field'         => $row->field,
            'label'         => $row->label,
            'type'          => $row->type,
            'db_type'       => $row->db_type,
            'length'        => $row->length,
            'scale'         => $row->scale,
            'required'      => (bool) $row->is_required,
            'unique'        => (bool) $row->is_unique,
            'index'         => (bool) $row->is_index,
            'default'       => $row->default_value,
            'options'       => $this->decodeJson($row->options),
            'relation'      => $this->decodeJson($row->relation),
            'showif'        => $this->decodeJson($row->showif),
            'placeholder'   => $row->placeholder,
            'description'   => $row->description,
            'searchable'    => (bool) $row->searchable,
            'table_display' => (bool) $row->table_display,
            'sort_order'    => (int) $row->sort_order ?: $order,
        ], $order);
    }

    /**
     * @param array<string,mixed> $field
     * @return array<string,mixed>
     */
    private function canonicalizeField(array $field, int $order): array
    {
        $type = strtolower(trim((string) ($field['type'] ?? $field['form'] ?? 'text')));
        if ($type === 'switcher') {
            $type = 'switch';
        }

        $dbType = strtolower(trim((string) ($field['db_type'] ?? '')));
        if (!in_array($dbType, self::DB_TYPES, true)) {
            $dbType = self::defaultDbType($type);
        }

        $options = $field['options'] ?? [];
        if (is_string($options)) {
            $decoded = json_decode($options, true);
            $options = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($options)) {
            $options = [];
        }
        $normalizedOptions = [];
        foreach ($options as $key => $label) {
            $normalizedOptions[(string) $key] = (string) $label;
        }
        if ($type === 'switch' && $normalizedOptions === []) {
            $normalizedOptions = ['0' => 'Tidak', '1' => 'Ya'];
        }

        $relation = $field['relation'] ?? null;
        if (is_string($relation)) {
            $relation = $this->decodeJson($relation);
        }

        $showif = $field['showif'] ?? null;
        if (is_string($showif)) {
            $decoded = $this->decodeJson($showif);
            $showif = $decoded ?? $showif;
        }

        return [
            'field'         => (string) ($field['field'] ?? ''),
            'label'         => (string) ($field['label'] ?? ''),
            'type'          => $type,
            'db_type'       => $dbType,
            'length'        => isset($field['length']) && $field['length'] !== '' ? (int) $field['length'] : null,
            'scale'         => isset($field['scale']) && $field['scale'] !== '' ? (int) $field['scale'] : null,
            'required'      => $this->bool($field['required'] ?? false),
            'unique'        => $this->bool($field['unique'] ?? false),
            'index'         => $this->bool($field['index'] ?? false),
            'default'       => isset($field['default']) && $field['default'] !== '' ? (string) $field['default'] : null,
            'options'       => $normalizedOptions,
            'relation'      => is_array($relation) ? $relation : null,
            'showif'        => $showif,
            'placeholder'   => isset($field['placeholder']) && $field['placeholder'] !== '' ? (string) $field['placeholder'] : null,
            'description'   => isset($field['description']) && $field['description'] !== '' ? (string) $field['description'] : null,
            'searchable'    => $this->bool($field['searchable'] ?? false),
            'table_display' => $this->bool($field['table_display'] ?? true),
            'sort_order'    => (int) ($field['sort_order'] ?? $order),
        ];
    }

    /**
     * @param mixed $fields
     * @return array<int,array<string,mixed>>
     */
    private function validateFields(mixed $fields, array &$errors): array
    {
        if (!is_array($fields) || $fields === []) {
            $errors['fields'] = 'Minimal satu field diperlukan.';
            return [];
        }

        if (count($fields) > 60) {
            $errors['fields'] = 'Maksimal 60 field per collection.';
            return [];
        }

        $normalized = [];
        $seen = [];
        $order = 0;

        foreach (array_values($fields) as $index => $raw) {
            if (!is_array($raw)) {
                $errors['fields.' . $index] = 'Definisi field tidak valid.';
                continue;
            }

            $field = $this->canonicalizeField($raw, $order);
            $name  = strtolower($field['field']);
            $key   = 'fields.' . $index;

            if ($name === '') {
                $errors[$key . '.field'] = 'Nama field wajib diisi.';
                continue;
            }
            if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $name)) {
                $errors[$key . '.field'] = 'Nama field harus diawali huruf dan hanya berisi huruf kecil, angka, atau garis bawah.';
                continue;
            }
            if (in_array($name, self::RESERVED_FIELDS, true)) {
                $errors[$key . '.field'] = "Nama field '{$name}' dicadangkan oleh sistem.";
                continue;
            }
            if (isset($seen[$name])) {
                $errors[$key . '.field'] = "Field '{$name}' duplikat.";
                continue;
            }
            $seen[$name] = true;

            if (!in_array($field['type'], self::FORM_TYPES, true)) {
                $errors[$key . '.type'] = "Tipe form '{$field['type']}' tidak didukung.";
            }
            if (!in_array($field['db_type'], self::DB_TYPES, true)) {
                $errors[$key . '.db_type'] = "Tipe database '{$field['db_type']}' tidak didukung.";
            }
            if ($field['db_type'] === 'string' && $field['length'] !== null && ($field['length'] < 1 || $field['length'] > 1000)) {
                $errors[$key . '.length'] = 'Panjang string harus 1-1000.';
            }

            if (in_array($field['type'], ['select', 'radio', 'checkbox', 'switch'], true) && $field['options'] === []) {
                $errors[$key . '.options'] = 'Tipe ini membutuhkan daftar opsi.';
            }

            if ($field['type'] === 'relation') {
                $relation = $this->normalizeRelation($field['relation'] ?? null, $errors, $key . '.relation');
                if ($relation === null) {
                    continue;
                }
                $field['relation'] = $relation;
                if ($field['db_type'] === 'string') {
                    $field['db_type'] = 'integer';
                }
            } else {
                $field['relation'] = null;
            }

            if ($field['showif'] !== null) {
                $showifField = $this->showifFieldName($field['showif']);
                if ($showifField !== null && !isset($seen[$showifField])) {
                    $errors[$key . '.showif'] = "Field acuan showif '{$showifField}' harus didefinisikan sebelum field ini.";
                }
            }

            $field['field'] = $name;
            $field['label'] = $field['label'] !== '' ? $field['label'] : ucwords(str_replace('_', ' ', $name));
            $field['sort_order'] = $order++;
            $normalized[] = $field;
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $errors
     * @return array<string,mixed>|null
     */
    private function normalizeRelation(mixed $relation, array &$errors, string $key): ?array
    {
        if (is_string($relation)) {
            $relation = $this->decodeJson($relation);
        }

        if (!is_array($relation) || $relation === []) {
            $errors[$key] = 'Field relasi membutuhkan konfigurasi collection tujuan.';
            return null;
        }

        $targetSlug = trim((string) ($relation['collection'] ?? ''));
        $target     = $targetSlug !== '' ? $this->find($targetSlug) : null;

        $table = trim((string) ($relation['table'] ?? ($target['table'] ?? '')));
        if ($table === '') {
            $errors[$key] = 'Collection tujuan relasi tidak ditemukan.';
            return null;
        }

        $value = trim((string) ($relation['value'] ?? 'id'));
        $display = trim((string) ($relation['display'] ?? ''));
        if ($display === '' && $target !== null) {
            $display = $this->firstDisplayField($target);
        }

        if ($display === '') {
            $errors[$key] = 'Field display untuk relasi wajib diisi.';
            return null;
        }

        if ($target !== null) {
            $targetFields = array_column($target['fields'], 'field');
            if (!in_array($display, $targetFields, true)) {
                $errors[$key] = "Field display '{$display}' tidak ada pada collection '{$targetSlug}'.";
                return null;
            }
            if ($targetSlug !== '' && $target['slug'] !== $targetSlug) {
                $errors[$key] = "Collection '{$targetSlug}' tidak ditemukan.";
                return null;
            }
        }

        return [
            'collection' => $target['slug'] ?? ($targetSlug !== '' ? $targetSlug : null),
            'table'      => $table,
            'value'      => $value,
            'display'    => $display,
        ];
    }

    private function firstDisplayField(array $collection): string
    {
        foreach ($collection['fields'] as $field) {
            if (!empty($field['table_display']) && in_array($field['type'], ['text', 'email', 'textarea', 'select'], true)) {
                return $field['field'];
            }
        }

        return $collection['fields'][0]['field'] ?? 'id';
    }

    private function showifFieldName(mixed $showif): ?string
    {
        if (is_array($showif)) {
            if (isset($showif['field'])) {
                return (string) $showif['field'];
            }
            $first = array_key_first($showif);
            return $first !== null ? (string) $first : null;
        }

        if (is_string($showif) && preg_match('/^(\w+)\s*(?:==|!=|>=|<=|>|<)/', trim($showif), $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $errors
     */
    private function resolveTable(array $payload, string $slug, ?array $existing, bool $adoptExisting, array &$errors): string
    {
        $table = trim((string) ($payload['table'] ?? ''));
        if ($table === '') {
            $table = $existing['table'] ?? ($this->prefix . $slug);
        }

        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $table)) {
            $errors['table'] = 'Nama tabel hanya boleh huruf, angka, dan garis bawah.';
            return $table;
        }

        $reserved = array_values(array_unique([
            ...array_map('strval', [
                panelTable('users'), panelTable('user_profile'), panelTable('roles'),
                panelTable('role_privileges'), panelTable('cms_collections'),
                panelTable('cms_fields'), panelTable('cms_api_keys'), 'mein_options',
                'ph_migrations',
            ]),
        ]));

        if (in_array($table, $reserved, true)) {
            $errors['table'] = "Tabel '{$table}' dicadangkan oleh sistem.";
            return $table;
        }

        if ($existing !== null && ($existing['source'] ?? 'db') === 'db' && $existing['table'] !== $table) {
            $errors['table'] = 'Nama tabel tidak dapat diubah setelah collection dibuat.';
            return $table;
        }

        $owner = null;
        foreach ($this->dbCollections() as $collection) {
            if ($collection['table'] === $table) {
                $owner = $collection;
                break;
            }
        }

        if ($owner !== null && (int) $owner['id'] !== (int) ($existing['id'] ?? 0)) {
            $errors['table'] = "Tabel '{$table}' sudah dipakai collection '{$owner['slug']}'.";
            return $table;
        }

        $synchronizer = new TableSynchronizer($this->prefix);
        if ($owner === null && $synchronizer->tableExists($table) && !$adoptExisting) {
            $errors['table'] = "Tabel '{$table}' sudah ada. Gunakan import YAML/konfirmasi adopsi tabel.";
        }

        return $table;
    }

    private function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'on', 'yes', 'ya'], true);
    }

    private function decodeJson(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }
}
