<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Database;

use Cycle\Database\DatabaseInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionLease;

/**
 * Fastest strategy: one {@see DatabaseInterface} per process, shared by every request.
 *
 * Only safe when database calls never yield (classic blocking PDO without
 * coroutine runtime hooks). Under Swoole/Swow coroutine drivers with PDO hooks
 * use `pooled` or `per-context` instead.
 */
final class ProcessSharedConnectionSource extends AbstractConnectionSource
{
    /** @var array<string, DatabaseInterface> */
    private array $databases = [];

    public function lease(DatabaseConfig $config, string $database): ConnectionLease
    {
        $this->databases[$database] ??= $this->makeDatabase($config, $database);

        return new ConnectionLease($this->databases[$database], function (DatabaseInterface $database): void {
            $this->rollbackIfInTransaction($database);
        });
    }
}
