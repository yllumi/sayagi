<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Audit;

/**
 * Contract for audit log storage backends.
 */
interface AuditStoreInterface
{
    /**
     * Persist a single normalized audit record.
     *
     * @param array<string,mixed> $record
     */
    public function write(array $record): void;

    /**
     * Query audit records, newest first.
     *
     * Supported filters: action (string|string[]), status, actor_id, actor_type,
     * subject_type, subject_id, from, to, month (YYYY-MM), search, limit, offset.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function query(array $filters = []): array;

    /**
     * Count audit records matching the given filters (limit/offset ignored).
     *
     * @param array<string,mixed> $filters
     */
    public function count(array $filters = []): int;

    /**
     * Delete records older than $beforeDate (Y-m-d or Y-m-d H:i:s).
     * Returns the number of deleted records.
     */
    public function prune(string $beforeDate): int;
}
