<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\PooledConnectionSource;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(PooledConnectionSource::class)]
final class PooledConnectionSourceTest extends TestCase
{
    public function testReleasedConnectionIsReusedByTheNextLease(): void
    {
        $source = new PooledConnectionSource($this->config(), ['max_connections' => 2]);
        $config = $this->config();

        $first = $source->lease($config, 'default');
        $first->database()->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        $firstDriver = $first->database()->getDriver();
        $first->release();

        $second = $source->lease($config, 'default');

        // The pool hands the same underlying connection back.
        self::assertSame($firstDriver, $second->database()->getDriver());

        // Data written through the first lease is visible through the second one.
        self::assertSame('0', (string)$second->database()->query('SELECT COUNT(*) FROM sample')->fetchColumn());

        $second->release();
    }

    public function testDanglingTransactionIsRolledBackBeforeReturningToThePool(): void
    {
        $source = new PooledConnectionSource($this->config());
        $config = $this->config();

        $lease = $source->lease($config, 'default');
        $driver = $lease->database()->getDriver();
        $driver->connect();
        $driver->beginTransaction();

        $lease->release();

        self::assertSame(0, $driver->getTransactionLevel());

        $again = $source->lease($config, 'default');
        self::assertSame($driver, $again->database()->getDriver());

        $again->release();
    }

    public function testUnknownDatabaseThrows(): void
    {
        $source = new PooledConnectionSource($this->config());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('No connection pool configured');

        $source->lease($this->config(), 'missing');
    }

    private function config(): DatabaseConfig
    {
        return new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => Sqlite::fileDriver('pooled-' . bin2hex(random_bytes(4)))],
        ]);
    }
}
