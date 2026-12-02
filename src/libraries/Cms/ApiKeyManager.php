<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

use support\Db;

/**
 * Generates and verifies per-client API keys.
 *
 * Only a SHA-256 hash is stored; the plaintext key is shown once after
 * generation or regeneration.
 */
final class ApiKeyManager
{
    public const ALLOWED_SCOPES = ['read', 'write', 'delete'];

    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        try {
            $rows = Db::table(panelTable('cms_api_keys'))->orderBy('name')->get();
        } catch (\Throwable $e) {
            return [];
        }

        $keys = [];
        foreach ($rows as $row) {
            $keys[] = $this->hydrate($row);
        }

        return $keys;
    }

    public function find(int $id): ?array
    {
        try {
            $row = Db::table(panelTable('cms_api_keys'))->where('id', $id)->first();
        } catch (\Throwable $e) {
            return null;
        }

        return $row ? $this->hydrate($row) : null;
    }

    /**
     * @param array<string,mixed> $data
     * @return array{key:string,record:array<string,mixed>}
     */
    public function generate(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new CmsValidationException('Nama client wajib diisi.', ['name' => 'Nama client wajib diisi.']);
        }

        $scope = $this->normalizeScope($data['scope'] ?? ['read']);
        if ($scope === []) {
            throw new CmsValidationException('Pilih minimal satu scope.', ['scope' => 'Pilih minimal satu scope.']);
        }

        $plain  = 'cms_' . bin2hex(random_bytes(20));
        $prefix = substr($plain, 0, 12);
        $now    = date('Y-m-d H:i:s');

        $id = (int) Db::table(panelTable('cms_api_keys'))->insertGetId([
            'name'        => $name,
            'key_prefix'  => $prefix,
            'key_hash'    => hash('sha256', $plain),
            'scope'       => implode(',', $scope),
            'collections' => $this->encodeCollections($data['collections'] ?? null),
            'is_active'   => 1,
            'expires_at'  => $this->normalizeExpiry($data['expires_at'] ?? null),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        return ['key' => $plain, 'record' => $this->find($id)];
    }

    /**
     * @return array{key:string,record:array<string,mixed>}
     */
    public function regenerate(int $id): array
    {
        $record = $this->find($id);
        if ($record === null) {
            throw new CmsValidationException('API key tidak ditemukan.');
        }

        $plain  = 'cms_' . bin2hex(random_bytes(20));
        $prefix = substr($plain, 0, 12);

        Db::table(panelTable('cms_api_keys'))->where('id', $id)->update([
            'key_prefix' => $prefix,
            'key_hash'   => hash('sha256', $plain),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return ['key' => $plain, 'record' => $this->find($id)];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function update(int $id, array $data): array
    {
        if ($this->find($id) === null) {
            throw new CmsValidationException('API key tidak ditemukan.');
        }

        $row = ['updated_at' => date('Y-m-d H:i:s')];

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            if ($name === '') {
                throw new CmsValidationException('Nama client wajib diisi.', ['name' => 'Nama client wajib diisi.']);
            }
            $row['name'] = $name;
        }

        if (array_key_exists('scope', $data)) {
            $scope = $this->normalizeScope($data['scope']);
            if ($scope === []) {
                throw new CmsValidationException('Pilih minimal satu scope.', ['scope' => 'Pilih minimal satu scope.']);
            }
            $row['scope'] = implode(',', $scope);
        }

        if (array_key_exists('collections', $data)) {
            $row['collections'] = $this->encodeCollections($data['collections']);
        }

        if (array_key_exists('is_active', $data)) {
            $row['is_active'] = $this->bool($data['is_active']) ? 1 : 0;
        }

        if (array_key_exists('expires_at', $data)) {
            $row['expires_at'] = $this->normalizeExpiry($data['expires_at']);
        }

        Db::table(panelTable('cms_api_keys'))->where('id', $id)->update($row);

        return $this->find($id) ?? [];
    }

    public function delete(int $id): void
    {
        Db::table(panelTable('cms_api_keys'))->where('id', $id)->delete();
    }

    /**
     * Resolve a plaintext key into its client record.
     *
     * @throws CmsApiException
     * @return array<string,mixed>
     */
    public function authenticate(string $plain): array
    {
        $plain = trim($plain);
        if ($plain === '') {
            throw new CmsApiException('API key wajib dikirim.', 401, 'unauthenticated');
        }

        try {
            $row = Db::table(panelTable('cms_api_keys'))
                ->where('key_hash', hash('sha256', $plain))
                ->first();
        } catch (\Throwable $e) {
            throw new CmsApiException('API key tidak dapat diverifikasi.', 500, 'server_error');
        }

        if ($row === null) {
            throw new CmsApiException('API key tidak valid.', 401, 'unauthenticated');
        }

        if (!(bool) $row->is_active) {
            throw new CmsApiException('API key dinonaktifkan.', 403, 'key_disabled');
        }

        if (!empty($row->expires_at) && strtotime((string) $row->expires_at) < time()) {
            throw new CmsApiException('API key kedaluwarsa.', 403, 'key_expired');
        }

        $lastUsed = !empty($row->last_used_at) ? strtotime((string) $row->last_used_at) : 0;
        if ($lastUsed < time() - 60) {
            Db::table(panelTable('cms_api_keys'))
                ->where('id', $row->id)
                ->update(['last_used_at' => date('Y-m-d H:i:s')]);
        }

        return $this->hydrate($row);
    }

    /**
     * @param array<string,mixed> $client
     */
    public function allows(array $client, string $slug, string $action): bool
    {
        $scopes = (array) ($client['scope'] ?? []);
        if (!in_array($action, $scopes, true)) {
            return false;
        }

        $collections = $client['collections'] ?? null;
        if (is_array($collections) && $collections !== [] && !in_array($slug, $collections, true)) {
            return false;
        }

        return true;
    }

    /**
     * @param object $row
     * @return array<string,mixed>
     */
    private function hydrate(object $row): array
    {
        $collections = null;
        if (!empty($row->collections)) {
            $decoded = json_decode((string) $row->collections, true);
            $collections = is_array($decoded) ? array_values(array_map('strval', $decoded)) : null;
        }

        $scope = array_values(array_filter(array_map('trim', explode(',', (string) ($row->scope ?? '')))));

        return [
            'id'           => (int) $row->id,
            'name'         => (string) $row->name,
            'key_prefix'   => (string) $row->key_prefix,
            'scope'        => $scope,
            'scope_raw'    => (string) ($row->scope ?? ''),
            'collections'  => $collections,
            'is_active'    => (bool) $row->is_active,
            'expires_at'   => $row->expires_at,
            'last_used_at' => $row->last_used_at,
            'created_at'   => $row->created_at,
        ];
    }

    /**
     * @param mixed $scope
     * @return string[]
     */
    private function normalizeScope(mixed $scope): array
    {
        $values = is_array($scope) ? $scope : explode(',', (string) $scope);
        $values = array_map('strtolower', array_map('trim', $values));

        return array_values(array_unique(array_intersect($values, self::ALLOWED_SCOPES)));
    }

    /**
     * @param mixed $collections
     */
    private function encodeCollections(mixed $collections): ?string
    {
        if ($collections === null || $collections === '' || $collections === []) {
            return null; // null = all collections
        }

        $values = is_array($collections) ? $collections : explode(',', (string) $collections);
        $values = array_values(array_filter(array_map('trim', array_map('strval', $values)), static fn ($v) => $v !== ''));

        return $values === [] ? null : json_encode($values, JSON_UNESCAPED_UNICODE);
    }

    private function normalizeExpiry(mixed $expiresAt): ?string
    {
        if ($expiresAt === null || $expiresAt === '') {
            return null;
        }

        $timestamp = strtotime((string) $expiresAt);

        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }

    private function bool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array((string) $value, ['1', 'true', 'on', 'yes'], true);
    }
}
