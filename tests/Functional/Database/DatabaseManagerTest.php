<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use Cycle\Database\Exception\ConfigException;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversClass(DatabaseManager::class)]
final class DatabaseManagerTest extends TestCase
{
    private string $name;

    protected function setUp(): void
    {
        $this->name = 'manager-' . bin2hex(random_bytes(4));
    }

    public function testLeaseIsContextScopedAndIsolatedBetweenContexts(): void
    {
        $manager = $this->manager(new ArrayContextStore());

        $storeA = new ArrayContextStore();
        $storeB = new ArrayContextStore();

        $dbA = $this->manager($storeA)->database();
        $dbB = $this->manager($storeB)->database();

        self::assertNotSame($dbA, $dbB);

        // A second call within the same context returns the same lease.
        self::assertSame($dbA, $this->manager($storeA)->database());
    }

    public function testDefaultDatabaseIsUsedWhenNameIsOmitted(): void
    {
        $manager = $this->manager(new ArrayContextStore());

        self::assertSame($manager->database(), $manager->database('default'));
    }

    public function testUnknownDatabaseThrows(): void
    {
        $manager = $this->manager(new ArrayContextStore());

        $this->expectException(ConfigException::class);

        $manager->database('missing');
    }

    public function testDestroyReleasesLeaseAndDisconnects(): void
    {
        $store = new ArrayContextStore();
        $manager = $this->manager($store);

        $database = $manager->database();
        $driver = $database->getDriver();

        self::assertFalse($driver->isConnected());

        $database->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        self::assertTrue($driver->isConnected());

        $store->destroy();

        self::assertFalse($driver->isConnected());
    }

    public function testDanglingTransactionIsRolledBackOnRelease(): void
    {
        $store = new ArrayContextStore();
        $database = $this->manager($store)->database();
        $driver = $database->getDriver();

        $database->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');
        $driver->beginTransaction();

        self::assertSame(1, $driver->getTransactionLevel());

        $store->destroy();

        self::assertSame(0, $driver->getTransactionLevel());
    }

    public function testExceptionInsideTransactionIsCleanedUpOnContextDestroy(): void
    {
        $store = new ArrayContextStore();
        $manager = $this->manager($store);
        $database = $manager->database();
        $driver = $database->getDriver();

        $database->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        try {
            $driver->beginTransaction();
            $database->execute('INSERT INTO sample (id) VALUES (1)');

            throw new RuntimeException('boom in user code');
        } catch (RuntimeException) {
            // The exception escapes user code without a rollback —
            // context destruction must clean the connection up anyway.
        }

        $store->destroy();

        self::assertSame(0, $driver->getTransactionLevel());
        self::assertFalse($driver->isConnected());

        // The uncommitted write was discarded: a fresh context sees an empty table.
        $fresh = $this->manager(new ArrayContextStore())->database();

        self::assertSame('0', (string)$fresh->query('SELECT COUNT(*) FROM sample')->fetchColumn());
    }

    public function testNativeTransactionHelperRollsBackOnException(): void
    {
        $store = new ArrayContextStore();
        $database = $this->manager($store)->database();
        $driver = $database->getDriver();

        $database->execute('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

        try {
            $database->transaction(static function ($db): void {
                $db->execute('INSERT INTO sample (id) VALUES (1)');

                throw new RuntimeException('boom inside transaction()');
            });
        } catch (RuntimeException) {
            // transaction() must rethrow after rolling back.
        }

        // transaction() rolled back and rethrew: no dangling state, no written row.
        self::assertSame(0, $driver->getTransactionLevel());
        self::assertSame('0', (string)$database->query('SELECT COUNT(*) FROM sample')->fetchColumn());
    }

    public function testManagerExposesConfig(): void
    {
        $manager = $this->manager(new ArrayContextStore());

        self::assertSame('default', $manager->config()->getDefaultDatabase());
    }

    private function manager(ArrayContextStore $store): DatabaseManager
    {
        $config = new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => Sqlite::fileDriver($this->name)],
        ]);

        return new DatabaseManager($config, new PerContextConnectionSource(), $store);
    }
}
