<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(PerContextConnectionSource::class)]
final class PerContextConnectionSourceTest extends TestCase
{
    public function testEveryLeaseGetsANewConnectionReleasedOnRelease(): void
    {
        $source = new PerContextConnectionSource();
        $config = $this->config();

        $first = $source->lease($config, 'default');
        $first->database()->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        self::assertTrue($first->database()->getDriver()->isConnected());

        $first->release();
        $first->release(); // idempotent

        self::assertTrue($first->isReleased());
        self::assertFalse($first->database()->getDriver()->isConnected());

        $second = $source->lease($config, 'default');

        self::assertNotSame($first->database(), $second->database());
        self::assertNotSame($first->database()->getDriver(), $second->database()->getDriver());

        $second->release();
    }

    public function testDanglingTransactionIsRolledBackBeforeDisconnect(): void
    {
        $source = new PerContextConnectionSource();
        $lease = $source->lease($this->config(), 'default');

        $driver = $lease->database()->getDriver();
        $driver->connect();
        $driver->beginTransaction();

        $lease->release();

        self::assertFalse($driver->isConnected());
        self::assertSame(0, $driver->getTransactionLevel());
    }

    private function config(): DatabaseConfig
    {
        return new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => Sqlite::fileDriver('per-context-' . bin2hex(random_bytes(4)))],
        ]);
    }
}
