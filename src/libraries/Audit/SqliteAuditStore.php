<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Audit;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Store audit records in monthly SQLite files: YYYY-MM.sqlite (or .db).
 *
 * Each month gets its own self-contained database file with an `audit_logs`
 * table that is created lazily on first write.
 */
final class SqliteAuditStore implements AuditStoreInterface
{
    /** @var array<string,PDO> */
    private static array $connections = [];

    private string $directory;

    private string $extension;

    private string $table;

    public function __construct(string $directory, string $extension = 'sqlite', string $table = 'audit_logs')
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new InvalidArgumentException('Invalid audit table name.');
        }

        $extension = ltrim(trim($extension), '.');
        $extension = (string) preg_replace('/[^A-Za-z0-9]/', '', $extension);

        $this->directory = rtrim($directory, "/\\");
        $this->extension = $extension !== '' ? $extension : 'sqlite';
        $this->table     = $table;
    }

    public function write(array $record): void
    {
        $file = $this->fileForDate((string) ($record['created_at'] ?? date('Y-m-d H:i:s')));
        $pdo  = $this->connection($file);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->quotedTable(),
            'trace_id, actor_id, actor_type, action, subject_type, subject_id, status, ip, user_agent, metadata, created_at',
            ':trace_id, :actor_id, :actor_type, :action, :subject_type, :subject_id, :status, :ip, :user_agent, :metadata, :created_at'
        );

        $statement = $pdo->prepare($sql);
        $statement->execute([
            ':trace_id'     => $record['trace_id'] ?? null,
            ':actor_id'     => $record['actor_id'] ?? null,
            ':actor_type'   => (string) ($record['actor_type'] ?? 'user'),
            ':action'       => (string) ($record['action'] ?? ''),
            ':subject_type' => $record['subject_type'] ?? null,
            ':subject_id'   => $record['subject_id'] ?? null,
            ':status'       => (string) ($record['status'] ?? 'success'),
            ':ip'           => $record['ip'] ?? null,
            ':user_agent'   => $record['user_agent'] ?? null,
            ':metadata'     => $record['metadata'] ?? null,
            ':created_at'   => (string) ($record['created_at'] ?? date('Y-m-d H:i:s')),
        ]);
    }

    public function query(array $filters = []): array
    {
        $rows = [];

        foreach ($this->files($filters) as $file) {
            $pdo = $this->openExisting($file);
            if ($pdo === null) {
                continue;
            }

            [$where, $params] = $this->buildWhere($filters);
            $statement = $pdo->prepare(sprintf('SELECT * FROM %s%s', $this->quotedTable(), $where));
            $statement->execute($params);

            foreach ($statement->fetchAll() as $row) {
                $rows[] = $this->normalizeRow((array) $row);
            }
        }

        usort($rows, static function (array $left, array $right): int {
            $byDate = strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
            if ($byDate !== 0) {
                return $byDate;
            }

            return ((int) ($right['id'] ?? 0)) <=> ((int) ($left['id'] ?? 0));
        });

        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $limit  = isset($filters['limit']) ? max(0, (int) $filters['limit']) : null;

        return array_slice($rows, $offset, $limit);
    }

    public function count(array $filters = []): int
    {
        $total = 0;

        foreach ($this->files($filters) as $file) {
            $pdo = $this->openExisting($file);
            if ($pdo === null) {
                continue;
            }

            [$where, $params] = $this->buildWhere($filters);
            $statement = $pdo->prepare(sprintf('SELECT COUNT(*) FROM %s%s', $this->quotedTable(), $where));
            $statement->execute($params);
            $total += (int) $statement->fetchColumn();
        }

        return $total;
    }

    public function prune(string $beforeDate): int
    {
        $deleted     = 0;
        $cutoffMonth = substr($beforeDate, 0, 7);
        $files       = $this->allFiles();

        foreach ($files as $month => $file) {
            $pdo = $this->openExisting($file);
            if ($pdo === null) {
                continue;
            }

            $statement = $pdo->prepare(sprintf('DELETE FROM %s WHERE created_at < :before', $this->quotedTable()));
            $statement->execute([':before' => $beforeDate]);
            $deleted += $statement->rowCount();

            $remaining = (int) $pdo->query(sprintf('SELECT COUNT(*) FROM %s', $this->quotedTable()))->fetchColumn();
            if ($remaining === 0 && $month <= $cutoffMonth) {
                $this->forgetConnection($file);
                $pdo = null;
                @unlink($file);
                @unlink($file . '-wal');
                @unlink($file . '-shm');
            }
        }

        return $deleted;
    }

    public static function resetConnections(): void
    {
        self::$connections = [];
    }

    private function fileForDate(string $date): string
    {
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            $timestamp = time();
        }

        $month = date('Y-m', $timestamp);

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Unable to create audit log directory: ' . $this->directory);
        }

        return $this->directory . DIRECTORY_SEPARATOR . $month . '.' . $this->extension;
    }

    private function connection(string $file): PDO
    {
        $key = $this->connectionKey($file);

        if (isset(self::$connections[$key]) && is_file($file)) {
            return self::$connections[$key];
        }

        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('PDO SQLite extension is required for sqlite audit logs.');
        }

        $pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        $this->ensureSchema($pdo);
        self::$connections[$key] = $pdo;

        return $pdo;
    }

    private function openExisting(string $file): ?PDO
    {
        if (!is_file($file)) {
            return null;
        }

        try {
            $pdo = $this->connection($file);
        } catch (Throwable) {
            return null;
        }

        return $this->tableExists($pdo) ? $pdo : null;
    }

    private function forgetConnection(string $file): void
    {
        unset(self::$connections[$this->connectionKey($file)]);
    }

    private function connectionKey(string $file): string
    {
        return $file . '|' . $this->table;
    }

    private function ensureSchema(PDO $pdo): void
    {
        $table = $this->quotedTable();

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . $table . ' ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, '
            . 'trace_id TEXT NULL, '
            . 'actor_id INTEGER NULL, '
            . 'actor_type TEXT NOT NULL DEFAULT \'user\', '
            . 'action TEXT NOT NULL, '
            . 'subject_type TEXT NULL, '
            . 'subject_id TEXT NULL, '
            . 'status TEXT NOT NULL DEFAULT \'success\', '
            . 'ip TEXT NULL, '
            . 'user_agent TEXT NULL, '
            . 'metadata TEXT NULL, '
            . 'created_at TEXT NOT NULL'
            . ')'
        );

        $pdo->exec('CREATE INDEX IF NOT EXISTS "idx_' . $this->table . '_actor_id" ON ' . $table . ' (actor_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS "idx_' . $this->table . '_action" ON ' . $table . ' (action)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS "idx_' . $this->table . '_created_at" ON ' . $table . ' (created_at)');
    }

    private function tableExists(PDO $pdo): bool
    {
        try {
            $statement = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $statement->execute([':name' => $this->table]);

            return $statement->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private function quotedTable(): string
    {
        return '"' . $this->table . '"';
    }

    /**
     * @return array<string,string> month (YYYY-MM) => absolute file path
     */
    private function allFiles(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }

        $pattern = '/^(\d{4}-\d{2})\.' . preg_quote($this->extension, '/') . '$/';
        $files   = [];

        foreach (scandir($this->directory) ?: [] as $entry) {
            if (preg_match($pattern, $entry, $matches)) {
                $files[$matches[1]] = $this->directory . DIRECTORY_SEPARATOR . $entry;
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,string>
     */
    private function files(array $filters): array
    {
        $files = $this->allFiles();

        if (!empty($filters['month'])) {
            $month = (string) $filters['month'];
            if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
                throw new InvalidArgumentException('Audit month filter must use YYYY-MM format.');
            }

            return isset($files[$month]) ? [$month => $files[$month]] : [];
        }

        $fromMonth = $this->monthFromDate((string) ($filters['from'] ?? ''));
        $toMonth   = $this->monthFromDate((string) ($filters['to'] ?? ''));

        return array_filter($files, static function (string $month) use ($fromMonth, $toMonth): bool {
            if ($fromMonth !== null && $month < $fromMonth) {
                return false;
            }
            if ($toMonth !== null && $month > $toMonth) {
                return false;
            }

            return true;
        }, ARRAY_FILTER_USE_KEY);
    }

    private function monthFromDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        return preg_match('/^(\d{4}-\d{2})/', $value, $matches) ? $matches[1] : null;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:array<int,mixed>}
     */
    private function buildWhere(array $filters): array
    {
        $clauses = [];
        $params  = [];

        if (isset($filters['action']) && $filters['action'] !== '') {
            $actions = is_array($filters['action']) ? array_values($filters['action']) : [(string) $filters['action']];
            if ($actions !== []) {
                $placeholders = [];
                foreach ($actions as $index => $action) {
                    $key = ':action_' . $index;
                    $placeholders[] = $key;
                    $params[$key] = (string) $action;
                }
                $clauses[] = 'action IN (' . implode(', ', $placeholders) . ')';
            }
        }

        foreach (['status', 'actor_type', 'subject_type', 'subject_id'] as $column) {
            if (isset($filters[$column]) && $filters[$column] !== '') {
                $key = ':' . $column;
                $clauses[] = $column . ' = ' . $key;
                $params[$key] = (string) $filters[$column];
            }
        }

        if (isset($filters['actor_id']) && $filters['actor_id'] !== '') {
            $clauses[] = 'actor_id = :actor_id';
            $params[':actor_id'] = (int) $filters['actor_id'];
        }

        if (!empty($filters['month'])) {
            [$start, $end] = $this->monthRange((string) $filters['month']);
            $clauses[] = 'created_at >= :month_start';
            $clauses[] = 'created_at < :month_end';
            $params[':month_start'] = $start;
            $params[':month_end']   = $end;
        }

        if (!empty($filters['from'])) {
            $clauses[] = 'created_at >= :from';
            $params[':from'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['from'])
                ? $filters['from'] . ' 00:00:00'
                : (string) $filters['from'];
        }

        if (!empty($filters['to'])) {
            $clauses[] = 'created_at <= :to';
            $params[':to'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['to'])
                ? $filters['to'] . ' 23:59:59'
                : (string) $filters['to'];
        }

        if (!empty($filters['search'])) {
            $term = '%' . (string) $filters['search'] . '%';
            $clauses[] = '(action LIKE :search OR subject_type LIKE :search OR subject_id LIKE :search OR ip LIKE :search OR user_agent LIKE :search)';
            $params[':search'] = $term;
        }

        return [$clauses !== [] ? ' WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    /**
     * @return array{0:string,1:string}
     */
    private function monthRange(string $month): array
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            throw new InvalidArgumentException('Audit month filter must use YYYY-MM format.');
        }

        $start = new DateTimeImmutable($month . '-01 00:00:00');

        return [$start->format('Y-m-d H:i:s'), $start->modify('+1 month')->format('Y-m-d H:i:s')];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function normalizeRow(array $row): array
    {
        if (array_key_exists('id', $row)) {
            $row['id'] = (int) $row['id'];
        }
        if (array_key_exists('actor_id', $row) && $row['actor_id'] !== null) {
            $row['actor_id'] = (int) $row['actor_id'];
        }
        if (isset($row['metadata']) && is_string($row['metadata']) && $row['metadata'] !== '') {
            $decoded = json_decode($row['metadata'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $row['metadata'] = $decoded;
            }
        }

        return $row;
    }
}
