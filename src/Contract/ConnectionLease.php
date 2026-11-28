<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Closure;
use Cycle\Database\DatabaseInterface;

/**
 * A scoped, releasable handle to a {@see DatabaseInterface}.
 *
 * Encapsulates *when* and *how* the underlying connection is given back
 * (pool return, disconnect, transaction cleanup), keeping the manager free
 * of lifecycle policies.
 */
final class ConnectionLease
{
    private bool $released = false;

    public function __construct(
        private readonly DatabaseInterface $database,
        private readonly Closure $releaser,
    ) {}

    public function database(): DatabaseInterface
    {
        return $this->database;
    }

    /**
     * Idempotently release the lease (rollback dangling transactions, return
     * the connection to its owner).
     */
    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        ($this->releaser)($this->database);
    }

    public function isReleased(): bool
    {
        return $this->released;
    }
}
