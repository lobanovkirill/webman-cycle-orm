<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use InvalidArgumentException;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\PooledConnectionSource;
use KLobanov\CycleOrm\Tests\Fixture\CollectingLogger;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use WeakMap;
use Workerman\Coroutine\Pool as WorkermanPool;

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
        $logger = new CollectingLogger();
        $source = new PooledConnectionSource($this->config(), [], $logger);
        $config = $this->config();

        $lease = $source->lease($config, 'default');
        $driver = $lease->database()->getDriver();
        $driver->connect();
        $driver->beginTransaction();

        $lease->release();

        self::assertSame(0, $driver->getTransactionLevel());

        // The forgotten transaction is reported so it can be traced back to user code.
        $warnings = array_values(array_filter(
            $logger->records,
            static fn (array $record): bool => str_contains((string)$record['message'], 'did you forget to commit'),
        ));
        self::assertCount(1, $warnings);

        $again = $source->lease($config, 'default');
        self::assertSame($driver, $again->database()->getDriver());

        $again->release();
    }

    public function testConnectionIsDisconnectedWhenThePoolRefusesIt(): void
    {
        $logger = new CollectingLogger();
        $source = new PooledConnectionSource($this->config(), ['max_connections' => 2], $logger);
        $config = $this->config();

        $lease = $source->lease($config, 'default');
        $database = $lease->database();
        $driver = $database->getDriver();
        $database->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        self::assertTrue($driver->isConnected());

        // Simulate the connection leaving the pool's ownership (expired/closed):
        // drop it from the pool's connection map, so the releaser's put() must fail.
        $pools = new ReflectionProperty(PooledConnectionSource::class, 'pools');
        /** @var array<string, WorkermanPool> $map */
        $map = $pools->getValue($source);
        $owned = new ReflectionProperty(WorkermanPool::class, 'connections');
        /** @var WeakMap<object, true> $connections */
        $connections = $owned->getValue($map['default']);
        unset($connections[$database]);

        $lease->release();

        // The failed put() is swallowed and the broken handle is force-disconnected.
        self::assertFalse($driver->isConnected());

        $warnings = array_values(array_filter(
            $logger->records,
            static fn (array $record): bool => str_contains((string)$record['message'], 'could not be returned to the pool'),
        ));
        self::assertCount(1, $warnings);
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
