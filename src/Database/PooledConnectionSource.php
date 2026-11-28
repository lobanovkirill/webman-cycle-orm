<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Database;

use Cycle\Database\DatabaseInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionLease;
use KLobanov\CycleOrm\Contract\PoolOptionsInterface;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Throwable;
use Workerman\Coroutine\Pool as WorkermanPool;

/**
 * Coroutine-safe connection reuse: a {@see WorkermanPool} per named database.
 * Including wait timeouts, idle timeouts,
 * heartbeat checks and graceful release back to the pool.
 */
final class PooledConnectionSource extends AbstractConnectionSource
{
    /** @var array<string, WorkermanPool> */
    private array $pools = [];

    private static int $leaseCount = 0;
    private static int $releaseCount = 0;

    /**
     * @param array<string, float|int> $poolOptions global defaults, e.g.
     *      ['min_connections' => 1, 'max_connections' => 10, 'wait_timeout' => 3.0,
     *       'idle_timeout' => 60.0, 'heartbeat_interval' => 50.0]
     */
    public function __construct(
        DatabaseConfig $config,
        private readonly array $poolOptions = [],
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($logger);

        foreach (array_keys($config->getDatabases()) as $name) {
            $this->pools[(string)$name] = $this->makePool($config, (string)$name);
        }
    }

    /**
     * @throws Throwable
     */
    public function lease(DatabaseConfig $config, string $database): ConnectionLease
    {
        $pool = $this->pools[$database]
            ?? throw new InvalidArgumentException("No connection pool configured for database `{$database}`");

        /** @var DatabaseInterface $db */
        $db = $pool->get();
        ++self::$leaseCount;
        $this->logger?->info('[Pool Debug] Lease #' . self::$leaseCount . " for database `{$database}`");

        return new ConnectionLease($db, function (DatabaseInterface $database) use ($pool): void {
            $this->rollbackIfInTransaction($database);

            try {
                $pool->put($database);

                ++self::$releaseCount;
                $this->logger?->info('[Pool Debug] Release #' . self::$releaseCount);
            } catch (Throwable $e) {
                // Connection no longer belongs to the pool (expired/closed) — ensure it is dropped.
                $this->logger?->warning(
                    '[cycle-orm] Connection could not be returned to the pool: {error}',
                    ['error' => $e->getMessage(), 'database' => $database->getName()]
                );
                $database->getDriver()->disconnect();
            }
        });
    }

    private function makePool(DatabaseConfig $config, string $database): WorkermanPool
    {
        $options = $this->poolOptions;
        $driverConfig = $config->getDriverConfig($database);

        if ($driverConfig instanceof PoolOptionsInterface) {
            $options = array_merge($options, $driverConfig->poolOptions());
        }

        $max = (int)($options['max_connections'] ?? 10);
        $pool = new WorkermanPool(
            $max,
            [
                'min_connections' => (int)($options['min_connections'] ?? 1),
                'wait_timeout' => (float)($options['wait_timeout'] ?? 10.0),
                'idle_timeout' => (float)($options['idle_timeout'] ?? 60.0),
                'heartbeat_interval' => (float)($options['heartbeat_interval'] ?? 50.0),
            ],
        );

        $pool->setConnectionCreator(fn (): DatabaseInterface => $this->makeDatabase($config, $database));
        $pool->setConnectionCloser(static function (object $connection): void {
            if ($connection instanceof DatabaseInterface) {
                $connection->getDriver()->disconnect();
            }
        });
        $pool->setHeartbeatChecker(function (object $connection) use ($database): bool {
            if (!$connection instanceof DatabaseInterface) {
                return false;
            }

            try {
                $connection->query('SELECT 1')->fetchAll();

                return true;
            } catch (Throwable) {
                $this->logger?->warning(
                    '[cycle-orm] Heartbeat check failed for database `{database}`, reconnecting…',
                    ['database' => $database]
                );

                return false;
            }
        });

        return $pool;
    }
}
