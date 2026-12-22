<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Audit;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use support\Db;

/**
 * Store audit records in the application's MySQL database.
 */
final class MysqlAuditStore implements AuditStoreInterface
{
    private ?string $connection;

    private string $table;

    public function __construct(?string $connection = null, string $table = 'audit_logs')
    {
        $connection = $connection !== null ? trim($connection) : null;
        $this->connection = $connection === '' ? null : $connection;
        $this->table      = $table;
    }

    public function write(array $record): void
    {
        $this->table()->insert([
            'trace_id'     => $record['trace_id'] ?? null,
            'actor_id'     => $record['actor_id'] ?? null,
            'actor_type'   => (string) ($record['actor_type'] ?? 'user'),
            'action'       => (string) ($record['action'] ?? ''),
            'subject_type' => $record['subject_type'] ?? null,
            'subject_id'   => $record['subject_id'] ?? null,
            'status'       => (string) ($record['status'] ?? 'success'),
            'ip'           => $record['ip'] ?? null,
            'user_agent'   => $record['user_agent'] ?? null,
            'metadata'     => $record['metadata'] ?? null,
            'created_at'   => (string) ($record['created_at'] ?? date('Y-m-d H:i:s')),
        ]);
    }

    public function query(array $filters = []): array
    {
        $query = $this->table();
        $this->applyFilters($query, $filters);
        $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if (isset($filters['limit'])) {
            $query->limit(max(0, (int) $filters['limit']));
        }
        if (isset($filters['offset'])) {
            $query->offset(max(0, (int) $filters['offset']));
            if (!isset($filters['limit'])) {
                $query->limit(PHP_INT_MAX);
            }
        }

        $rows = [];
        foreach ($query->get() as $row) {
            $rows[] = $this->normalizeRow((array) $row);
        }

        return $rows;
    }

    public function count(array $filters = []): int
    {
        $query = $this->table();
        $this->applyFilters($query, $filters);

        return (int) $query->count();
    }

    public function prune(string $beforeDate): int
    {
        return (int) $this->table()->where('created_at', '<', $beforeDate)->delete();
    }

    private function table(): Builder
    {
        $connection = $this->connection !== null
            ? Db::connection($this->connection)
            : Db::connection();

        return $connection->table($this->table);
    }

    /**
     * @param array<string,mixed> $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (isset($filters['action']) && $filters['action'] !== '') {
            $action = $filters['action'];
            is_array($action)
                ? $query->whereIn('action', $action)
                : $query->where('action', (string) $action);
        }

        foreach (['status', 'actor_type', 'subject_type', 'subject_id'] as $column) {
            if (isset($filters[$column]) && $filters[$column] !== '') {
                $query->where($column, (string) $filters[$column]);
            }
        }

        if (isset($filters['actor_id']) && $filters['actor_id'] !== '') {
            $query->where('actor_id', (int) $filters['actor_id']);
        }

        if (!empty($filters['month'])) {
            [$start, $end] = $this->monthRange((string) $filters['month']);
            $query->where('created_at', '>=', $start)->where('created_at', '<', $end);
        }

        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $this->normalizeStart((string) $filters['from']));
        }

        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $this->normalizeEnd((string) $filters['to']));
        }

        if (!empty($filters['search'])) {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['search']) . '%';
            $query->where(function (Builder $nested) use ($term): void {
                $nested->where('action', 'like', $term)
                    ->orWhere('subject_type', 'like', $term)
                    ->orWhere('subject_id', 'like', $term)
                    ->orWhere('ip', 'like', $term)
                    ->orWhere('user_agent', 'like', $term);
            });
        }
    }

    private function normalizeStart(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value . ' 00:00:00' : $value;
    }

    private function normalizeEnd(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value . ' 23:59:59' : $value;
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
