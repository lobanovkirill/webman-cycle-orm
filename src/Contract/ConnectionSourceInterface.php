<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Exception\ConfigException;
use Cycle\Database\Exception\StatementException;
use KLobanov\CycleOrm\Config\DatabaseConfig;

/**
 * Strategy that produces a scoped {@see DatabaseInterface} lease.
 *
 * Implementations decide how the underlying connection is created, reused and
 * released (per-context, pooled or process-shared). The manager only relies on
 * this abstraction — swap implementations via configuration, never via code changes.
 *
 * @api
 */
interface ConnectionSourceInterface
{
    /**
     * Acquire a database lease for the given named database.
     *
     * Callers MUST invoke {@see ConnectionLease::release()} exactly once when the
     * lease is no longer needed.
     *
     * @throws ConfigException when the database/connection is not defined
     * @throws StatementException when the driver self-test query fails
     */
    public function lease(DatabaseConfig $config, string $database): ConnectionLease;
}
