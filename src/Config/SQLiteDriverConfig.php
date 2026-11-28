<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Config;

use Cycle\Database\Config\SQLite\ConnectionConfig;
use Cycle\Database\Config\SQLite\MemoryConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig as CycleSQLiteDriverConfig;
use Cycle\Database\Driver\SQLite\SQLiteDriver;
use KLobanov\CycleOrm\Contract\PoolOptionsInterface;

/**
 * SQLite driver config with attachable pool options (webman/workerman pool).
 */
final class SQLiteDriverConfig extends CycleSQLiteDriverConfig implements PoolOptionsInterface
{
    /**
     * @param array<string, float|int> $poolOptions
     */
    public function __construct(
        ?ConnectionConfig $connection = null,
        string $driver = SQLiteDriver::class,
        bool $reconnect = true,
        string $timezone = 'UTC',
        bool $queryCache = true,
        bool $readonlySchema = false,
        bool $readonly = false,
        array $options = [],
        private readonly array $poolOptions = [],
    ) {
        parent::__construct(
            connection: $connection ?? new MemoryConnectionConfig(),
            driver: $driver,
            reconnect: $reconnect,
            timezone: $timezone,
            queryCache: $queryCache,
            readonlySchema: $readonlySchema,
            readonly: $readonly,
            options: $options,
        );
    }

    public function poolOptions(): array
    {
        return $this->poolOptions;
    }
}
