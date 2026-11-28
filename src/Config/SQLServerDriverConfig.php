<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Config;

use Cycle\Database\Config\SQLServer\ConnectionConfig;
use Cycle\Database\Config\SQLServerDriverConfig as CycleSQLServerDriverConfig;
use Cycle\Database\Driver\SQLServer\SQLServerDriver;
use KLobanov\CycleOrm\Contract\PoolOptionsInterface;

/**
 * SQL Server driver config with attachable pool options (webman/workerman pool).
 */
final class SQLServerDriverConfig extends CycleSQLServerDriverConfig implements PoolOptionsInterface
{
    /**
     * @param array<string, float|int> $poolOptions
     */
    public function __construct(
        ConnectionConfig $connection,
        string $driver = SQLServerDriver::class,
        bool $reconnect = true,
        string $timezone = 'UTC',
        bool $queryCache = true,
        bool $readonlySchema = false,
        bool $readonly = false,
        array $options = [],
        private readonly array $poolOptions = [],
    ) {
        parent::__construct(
            connection: $connection,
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
