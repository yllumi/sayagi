<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries;

use InvalidArgumentException;
use Throwable;
use Webman\Http\Request;
use Yllumi\Sayagi\libraries\Audit\AuditStoreInterface;
use Yllumi\Sayagi\libraries\Audit\MysqlAuditStore;
use Yllumi\Sayagi\libraries\Audit\SqliteAuditStore;

/**
 * Audit trail facade.
 *
 * Storage is selected via config `plugin.yllumi.sayagi.app.audit_logs.driver`:
 *  - mysql : one `audit_logs` table in the configured database connection
 *  - sqlite: monthly files in `sqlite.path` (YYYY-MM.sqlite / YYYY-MM.db)
 *
 * Recording never throws: an audit failure must not break the audited action,
 * but it is reported to the server log so operators can alert on it.
 */
final class AuditLogger
{
    private static ?AuditStoreInterface $store = null;

    private static ?string $storeKey = null;

    private static ?AuditStoreInterface $overrideStore = null;

    /**
     * Record an audit event. Failures are swallowed and logged.
     *
     * @param array{
     *     trace_id?: string|null,
     *     actor_id?: int|null,
     *     actor_type?: string,
     *     subject_type?: string|null,
     *     subject_id?: string|int|null,
     *     status?: string,
     *     ip?: string|null,
     *     user_agent?: string|null,
     *     metadata?: mixed,
     *     created_at?: string,
     *     request?: Request|null
     * } $options
     */
    public static function record(string $action, array $options = []): void
    {
        if (!self::isEnabled()) {
            return;
        }

        try {
            self::store()->write(self::buildRecord($action, $options));
        } catch (Throwable $exception) {
            try {
                \support\Log::warning('[sayagi] audit log write failed: ' . $exception->getMessage());
            } catch (Throwable) {
                // Never let logging failures bubble up from an audit write.
            }
        }
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public static function query(array $filters = []): array
    {
        return self::store()->query($filters);
    }

    /**
     * @param array<string,mixed> $filters
     */
    public static function count(array $filters = []): int
    {
        return self::store()->count($filters);
    }

    public static function prune(string $beforeDate): int
    {
        return self::store()->prune($beforeDate);
    }

    /**
     * Use a custom store implementation (useful for tests or custom backends).
     */
    public static function setStore(?AuditStoreInterface $store): void
    {
        self::$overrideStore = $store;
        self::$store         = null;
        self::$storeKey      = null;
    }

    /**
     * Clear cached store state (e.g. after changing config in tests).
     */
    public static function reset(): void
    {
        self::$store         = null;
        self::$storeKey      = null;
        self::$overrideStore = null;
        SqliteAuditStore::resetConnections();
    }

    public static function isEnabled(): bool
    {
        $enabled = self::config()['enabled'] ?? true;

        if (is_string($enabled)) {
            return filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) $enabled;
    }

    public static function driver(): string
    {
        $driver = self::config()['driver'] ?? 'mysql';

        return strtolower(trim((string) $driver)) ?: 'mysql';
    }

    public static function store(): AuditStoreInterface
    {
        if (self::$overrideStore !== null) {
            return self::$overrideStore;
        }

        $config = self::config();
        $key    = serialize($config);

        if (self::$store !== null && self::$storeKey === $key) {
            return self::$store;
        }

        $driver = self::driver();
        $table  = function_exists('panelTable') ? panelTable('audit_logs') : 'audit_logs';

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $connection = $config['mysql']['connection'] ?? null;
            $store      = new MysqlAuditStore(
                is_string($connection) && trim($connection) !== '' ? trim($connection) : null,
                $table
            );
        } elseif ($driver === 'sqlite') {
            $path      = (string) ($config['sqlite']['path'] ?? 'runtime/audit_logs');
            $extension = (string) ($config['sqlite']['extension'] ?? 'sqlite');
            $store     = new SqliteAuditStore(self::resolvePath($path), $extension, $table);
        } else {
            throw new InvalidArgumentException('Unsupported audit_logs driver: ' . $driver);
        }

        self::$store    = $store;
        self::$storeKey = $key;

        return $store;
    }

    /**
     * @return array<string,mixed>
     */
    public static function config(): array
    {
        if (!function_exists('config')) {
            return [];
        }

        $config = config('plugin.yllumi.sayagi.app.audit_logs', []);

        return is_array($config) ? $config : [];
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private static function buildRecord(string $action, array $options): array
    {
        $action = trim($action);
        if ($action === '') {
            throw new InvalidArgumentException('Audit action is required.');
        }

        $sessionUser = self::sessionUser();
        $actorId     = array_key_exists('actor_id', $options)
            ? ($options['actor_id'] !== null ? (int) $options['actor_id'] : null)
            : (isset($sessionUser['user_id']) ? (int) $sessionUser['user_id'] : null);

        $request  = $options['request'] ?? null;
        $ip       = $options['ip'] ?? null;
        $userAgent = $options['user_agent'] ?? null;

        if ($request instanceof Request) {
            if ($ip === null && method_exists($request, 'getRealIp')) {
                $ip = $request->getRealIp();
            }
            if ($userAgent === null) {
                $userAgent = (string) $request->header('user-agent', '');
            }
        }

        $metadata = $options['metadata'] ?? null;
        if ($metadata !== null && !is_string($metadata)) {
            $encoded = json_encode(
                $metadata,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $metadata = $encoded === false ? null : $encoded;
        }

        $subjectId = $options['subject_id'] ?? null;
        if ($subjectId !== null) {
            $subjectId = substr((string) $subjectId, 0, 64);
        }

        return [
            'trace_id'     => isset($options['trace_id']) ? substr((string) $options['trace_id'], 0, 64) : null,
            'actor_id'     => $actorId,
            'actor_type'   => substr((string) ($options['actor_type'] ?? 'user'), 0, 32),
            'action'       => substr($action, 0, 64),
            'subject_type' => isset($options['subject_type']) ? substr((string) $options['subject_type'], 0, 64) : null,
            'subject_id'   => $subjectId,
            'status'       => substr((string) ($options['status'] ?? 'success'), 0, 16),
            'ip'           => is_string($ip) && $ip !== '' ? substr($ip, 0, 45) : null,
            'user_agent'   => is_string($userAgent) && $userAgent !== '' ? substr($userAgent, 0, 255) : null,
            'metadata'     => $metadata,
            'created_at'   => (string) ($options['created_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function sessionUser(): array
    {
        if (!function_exists('session')) {
            return [];
        }

        try {
            $user = session('user');

            return is_array($user) ? $user : [];
        } catch (Throwable) {
            return [];
        }
    }

    private static function resolvePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            $path = 'runtime/audit_logs';
        }

        $base    = function_exists('base_path') ? base_path() : (getcwd() ?: '.');
        $runtime = function_exists('runtime_path') ? runtime_path() : $base . '/runtime';

        $path = str_replace(['{base}', '{runtime}'], [$base, $runtime], $path);

        if (self::isAbsolutePath($path)) {
            return $path;
        }

        return rtrim($base, "/\\") . DIRECTORY_SEPARATOR . ltrim($path, "/\\");
    }

    private static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || (bool) preg_match('/^[A-Za-z]:[\\\\\\/]/', $path);
    }
}
