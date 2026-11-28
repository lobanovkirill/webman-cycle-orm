<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Database;

use Cycle\Database\DatabaseInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionLease;

/**
 * Default strategy: a brand-new {@see DatabaseInterface} per lease.
 *
 * Always coroutine-safe; release() rolls dangling transactions back and
 * disconnects the driver. Combine with PDO persistent connections (driver
 * config options) if you want the underlying socket to survive between requests.
 */
final class PerContextConnectionSource extends AbstractConnectionSource
{
    public function lease(DatabaseConfig $config, string $database): ConnectionLease
    {
        $db = $this->makeDatabase($config, $database);

        return new ConnectionLease($db, function (DatabaseInterface $database): void {
            $this->rollbackIfInTransaction($database);
            $database->getDriver()->disconnect();
        });
    }
}
