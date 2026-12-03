<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySQLTcpConnectionConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig as PostgresTcpConnectionConfig;
use KLobanov\CycleOrm\Config\MySQLDriverConfig;
use KLobanov\CycleOrm\Config\PostgresDriverConfig;
use RuntimeException;

/**
 * Environment-driven access to a real server database (MySQL / MariaDB /
 * PostgreSQL), shared by every test that can run against one:
 *
 *   CYCLE_TEST_DRIVER=mysql|pgsql, CYCLE_TEST_HOST, CYCLE_TEST_PORT,
 *   CYCLE_TEST_DATABASE, CYCLE_TEST_USER, CYCLE_TEST_PASSWORD.
 *
 * Additionally, CYCLE_TEST_CONNECTION_SOURCE=per-context|pooled|process-shared
 * overrides the connection strategy the runtime-matrix tests run with
 * ({@see connectionSource()}); when unset, each test keeps its own default
 * (`pooled` for the relation/inheritance matrices, `per-context` for the
 * non-HTTP context test).
 *
 * When the env is absent (local SQLite-only runs) {@see isConfigured()}
 * returns false and the tests either skip or fall back to SQLite.
 */
final class ServerDatabase
{
    public static function isConfigured(): bool
    {
        return getenv('CYCLE_TEST_DRIVER') !== false;
    }

    /**
     * The connection strategy requested via CYCLE_TEST_CONNECTION_SOURCE,
     * or null when the env is absent (tests then use their own defaults).
     */
    public static function connectionSource(): ?string
    {
        $source = getenv('CYCLE_TEST_CONNECTION_SOURCE');

        if ($source === false) {
            return null;
        }

        if (!\in_array($source, ['per-context', 'pooled', 'process-shared'], true)) {
            throw new RuntimeException("Unsupported CYCLE_TEST_CONNECTION_SOURCE `{$source}`.");
        }

        return $source;
    }

    public static function driverConfig(): MySQLDriverConfig|PostgresDriverConfig
    {
        $driver = (string)getenv('CYCLE_TEST_DRIVER');
        $host = (string)getenv('CYCLE_TEST_HOST');
        $port = (int)getenv('CYCLE_TEST_PORT');
        $database = (string)getenv('CYCLE_TEST_DATABASE');
        $user = (string)getenv('CYCLE_TEST_USER');
        $password = (string)getenv('CYCLE_TEST_PASSWORD');

        if ($driver !== 'mysql' && $driver !== 'pgsql') {
            throw new RuntimeException("Unsupported CYCLE_TEST_DRIVER `{$driver}`.");
        }

        \assert($host !== '' && $database !== '' && $user !== '' && $password !== '');
        \assert($port > 0);

        return match ($driver) {
            'mysql' => new MySQLDriverConfig(
                connection: new MySQLTcpConnectionConfig(
                    database: $database,
                    host: $host,
                    port: $port,
                    charset: 'utf8mb4',
                    user: $user,
                    password: $password,
                ),
            ),
            'pgsql' => new PostgresDriverConfig(
                connection: new PostgresTcpConnectionConfig(
                    database: $database,
                    host: $host,
                    port: $port,
                    user: $user,
                    password: $password,
                ),
            ),
        };
    }
}
