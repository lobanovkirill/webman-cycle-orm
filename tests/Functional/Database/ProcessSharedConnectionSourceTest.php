<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\ProcessSharedConnectionSource;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ProcessSharedConnectionSource::class)]
final class ProcessSharedConnectionSourceTest extends TestCase
{
    public function testEveryLeaseSharesTheSameConnection(): void
    {
        $source = new ProcessSharedConnectionSource();
        $config = $this->config();

        $first = $source->lease($config, 'default');
        $second = $source->lease($config, 'default');

        self::assertSame($first->database(), $second->database());

        $first->database()->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        $first->release();

        // Releasing one lease must NOT disconnect the shared connection.
        self::assertTrue($first->isReleased());
        self::assertTrue($first->database()->getDriver()->isConnected());

        $second->release();

        // Even the last release keeps the process-shared connection alive.
        self::assertTrue($first->database()->getDriver()->isConnected());
    }

    public function testConnectionSurvivesRelease(): void
    {
        $source = new ProcessSharedConnectionSource();
        $config = $this->config();

        $first = $source->lease($config, 'default');
        $first->database()->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');
        $first->release();

        // The process-shared connection stays alive and usable after release.
        $second = $source->lease($config, 'default');
        $second->database()->execute('INSERT INTO sample (id) VALUES (1)');

        self::assertSame('1', (string)$second->database()->query('SELECT COUNT(*) FROM sample')->fetchColumn());

        $second->release();
    }

    public function testDanglingTransactionIsRolledBackButConnectionStaysAlive(): void
    {
        $source = new ProcessSharedConnectionSource();
        $lease = $source->lease($this->config(), 'default');
        $driver = $lease->database()->getDriver();

        $lease->database()->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');
        $driver->beginTransaction();

        self::assertSame(1, $driver->getTransactionLevel());

        $lease->release();

        // The dangling transaction is rolled back, but the shared connection survives.
        self::assertSame(0, $driver->getTransactionLevel());
        self::assertTrue($driver->isConnected());
    }

    private function config(): DatabaseConfig
    {
        return new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => Sqlite::fileDriver('process-shared-' . bin2hex(random_bytes(4)))],
        ]);
    }
}
