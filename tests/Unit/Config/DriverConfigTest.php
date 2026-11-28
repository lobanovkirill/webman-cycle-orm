<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Config;

use Cycle\Database\Config\MySQL\ConnectionConfig as MySQLConnectionConfig;
use Cycle\Database\Config\Postgres\ConnectionConfig as PostgresConnectionConfig;
use Cycle\Database\Config\SQLServer\ConnectionConfig as SQLServerConnectionConfig;
use KLobanov\CycleOrm\Config\MySQLDriverConfig;
use KLobanov\CycleOrm\Config\PostgresDriverConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Config\SQLServerDriverConfig;
use KLobanov\CycleOrm\Contract\PoolOptionsInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(SQLiteDriverConfig::class)]
#[CoversClass(MySQLDriverConfig::class)]
#[CoversClass(PostgresDriverConfig::class)]
#[CoversClass(SQLServerDriverConfig::class)]
final class DriverConfigTest extends TestCase
{
    public function testSQLiteDefaultsToEmptyPoolOptions(): void
    {
        $config = new SQLiteDriverConfig();

        self::assertInstanceOf(PoolOptionsInterface::class, $config);
        self::assertSame([], $config->poolOptions());
    }

    public function testSQLitePoolOptionsAreExposed(): void
    {
        $config = new SQLiteDriverConfig(poolOptions: ['max_connections' => 5]);

        self::assertSame(['max_connections' => 5], $config->poolOptions());
    }

    public function testMySQLPoolOptions(): void
    {
        $config = new MySQLDriverConfig(
            connection: $this->createMock(MySQLConnectionConfig::class),
            poolOptions: ['max_connections' => 20, 'wait_timeout' => 1.5],
        );

        self::assertSame(['max_connections' => 20, 'wait_timeout' => 1.5], $config->poolOptions());
    }

    public function testPostgresPoolOptions(): void
    {
        $config = new PostgresDriverConfig(
            connection: $this->createMock(PostgresConnectionConfig::class),
            poolOptions: ['idle_timeout' => 30.0],
        );

        self::assertSame(['idle_timeout' => 30.0], $config->poolOptions());
    }

    public function testSQLServerPoolOptions(): void
    {
        $config = new SQLServerDriverConfig(
            connection: $this->createMock(SQLServerConnectionConfig::class),
            poolOptions: ['heartbeat_interval' => 10.0],
        );

        self::assertSame(['heartbeat_interval' => 10.0], $config->poolOptions());
    }
}
