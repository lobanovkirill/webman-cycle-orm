<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Database;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Exception\ConfigException;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionSourceInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Throwable;

/**
 * Shared building block for connection sources: instantiates a Cycle
 * {@see Database} from config and wires the PSR-3 logger into drivers.
 */
abstract class AbstractConnectionSource implements ConnectionSourceInterface
{
    public function __construct(
        protected readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * @throws ConfigException when the database references an unknown driver
     */
    protected function makeDatabase(DatabaseConfig $config, string $database): DatabaseInterface
    {
        $partial = $config->getDatabase($database);
        $this->ensureSqliteDirectory($config, $partial->getDriver());

        $name = $partial->getName();
        \assert($name !== '');

        return new Database(
            $name,
            $partial->getPrefix(),
            $this->makeDriver($config, $partial->getDriver()),
            $partial->getReadDriver() !== null
                ? $this->makeDriver($config, $partial->getReadDriver())
                : null,
        );
    }

    /**
     * Ensure the parent directory of a SQLite file connection exists
     * (PDO does not create missing directories).
     */
    protected function ensureSqliteDirectory(DatabaseConfig $config, string $driver): void
    {
        $driverConfig = $config->getDriverConfigs()[$driver] ?? null;

        if (!$driverConfig instanceof SQLiteDriverConfig) {
            return;
        }

        $connection = $driverConfig->connection;

        if ($connection instanceof FileConnectionConfig) {
            $file = $connection->database;
            $directory = \dirname($file);

            if ($file !== '' && $file !== ':memory:' && !is_dir($directory)
                && !mkdir($directory, 0o775, true) && !is_dir($directory)
            ) {
                throw new RuntimeException("Unable to create SQLite directory: {$directory}");
            }
        }
    }

    /**
     * Rollback any dangling transaction before the connection changes owner.
     * Protects long-running workers from "forgotten commit" poisoning.
     */
    protected function rollbackIfInTransaction(DatabaseInterface $database): void
    {
        $driver = $database->getDriver();

        if (!$driver->isConnected() || $driver->getTransactionLevel() === 0) {
            return;
        }

        try {
            $driver->rollbackTransaction();
            $this->logger?->warning(
                '[cycle-orm] Open transaction rolled back during connection release; did you forget to commit?',
                ['database' => $database->getName()]
            );
        } catch (Throwable $e) {
            $this->logger?->error(
                '[cycle-orm] Failed to rollback transaction during connection release: {error}',
                ['error' => $e->getMessage(), 'database' => $database->getName()]
            );
        }
    }

    private function makeDriver(DatabaseConfig $config, string $name): DriverInterface
    {
        $driver = $config->getDriver($name);

        if ($driver instanceof LoggerAwareInterface) {
            $driver->setLogger($this->logger ?? new NullLogger());
        }

        return $driver;
    }
}
