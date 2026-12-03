<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * In-memory PSR-3 logger counting the queries a Cycle driver executes: the
 * driver reports every successful query at the `info` level (see
 * `Cycle\Database\Driver\Driver`), so the recorded messages are the exact
 * SQL statements of the run.
 */
final class QueryCounterLogger extends AbstractLogger
{
    /** @var list<string> */
    private array $queries = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($level === LogLevel::INFO) {
            $this->queries[] = (string)$message;
        }
    }

    public function reset(): void
    {
        $this->queries = [];
    }

    /**
     * The number of logged queries, optionally only those touching the given
     * table (matched by the quoted or bare table name in the SQL).
     */
    public function count(?string $table = null): int
    {
        if ($table === null) {
            return \count($this->queries);
        }

        return \count(array_filter(
            $this->queries,
            static fn (string $sql): bool => str_contains($sql, '"' . $table . '"')
                || str_contains($sql, '`' . $table . '`')
                || str_contains($sql, ' ' . $table . ' '),
        ));
    }
}
