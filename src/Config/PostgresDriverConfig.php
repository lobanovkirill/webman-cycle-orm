<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Config;

use Cycle\Database\Config\Postgres\ConnectionConfig;
use Cycle\Database\Config\PostgresDriverConfig as CyclePostgresDriverConfig;
use Cycle\Database\Driver\Postgres\PostgresDriver;
use KLobanov\CycleOrm\Contract\PoolOptionsInterface;

/**
 * PostgreSQL driver config with attachable pool options (webman/workerman pool).
 */
final class PostgresDriverConfig extends CyclePostgresDriverConfig implements PoolOptionsInterface
{
    /**
     * @param array<string, float|int> $poolOptions
     */
    public function __construct(
        ConnectionConfig $connection,
        iterable|string $schema = self::DEFAULT_SCHEMA,
        string $driver = PostgresDriver::class,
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
            schema: $schema,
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
