<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Database;

use Cycle\Database\Config\MySQL\TcpConnectionConfig as MySQLTcpConnectionConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig as PostgresTcpConnectionConfig;
use Cycle\Database\Table;
use Cycle\Schema\Generator\SyncTables;
use Fiber;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Config\MySQLDriverConfig;
use KLobanov\CycleOrm\Config\PostgresDriverConfig;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Support\WebmanContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use support\Context;

/**
 * Smoke test against a real server database (MySQL / MariaDB / PostgreSQL).
 *
 * Driven by environment variables in CI:
 *   CYCLE_TEST_DRIVER=mysql|pgsql, CYCLE_TEST_HOST, CYCLE_TEST_PORT,
 *   CYCLE_TEST_DATABASE, CYCLE_TEST_USER, CYCLE_TEST_PASSWORD.
 *
 * Skipped locally, where only SQLite is available.
 * @internal
 */
final class DsnConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('CYCLE_TEST_DRIVER') === false) {
            self::markTestSkipped('CYCLE_TEST_DRIVER is not set; server database smoke tests run only in CI.');
        }
    }

    public function testConnectQueryAndWriteThroughThePluginStack(): void
    {
        $manager = new DatabaseManager($this->config(), new PerContextConnectionSource(), new ArrayContextStore());
        $database = $manager->database();

        // The driver self-test: a plain roundtrip query.
        self::assertSame('1', (string)$database->query('SELECT 1')->fetchColumn());

        // Portable DDL through the schema abstraction (no raw SQL dialects).
        $table = $database->table('cycle_smoke');
        \assert($table instanceof Table);

        $schema = $table->getSchema();

        if (!$schema->exists()) {
            $schema->primary('id');
            $schema->string('title');
            $schema->save();
        }

        self::assertTrue($table->exists());

        // Write and read back through the query builder.
        $database->insert('cycle_smoke')->columns(['title'])->values(['smoke'])->run();

        $rows = $database->select()->from('cycle_smoke')->where('title', 'smoke')->fetchAll();

        self::assertCount(1, $rows);

        $database->getDriver()->execute('DROP TABLE cycle_smoke');
    }

    /**
     * The release-time safety net must work on real servers too: a transaction
     * left open by user code (e.g. an exception skipped the rollback) is rolled
     * back when the context ends, and its writes are discarded.
     */
    public function testDanglingTransactionIsRolledBackOnContextDestroy(): void
    {
        $store = new ArrayContextStore();
        $manager = new DatabaseManager($this->config(), new PerContextConnectionSource(), $store);
        $database = $manager->database();
        $driver = $database->getDriver();

        $table = $database->table('cycle_tx_smoke');
        \assert($table instanceof Table);

        $schema = $table->getSchema();

        if (!$schema->exists()) {
            $schema->primary('id');
            $schema->string('title');
            $schema->save();
        }

        $driver->beginTransaction();
        $database->insert('cycle_tx_smoke')->columns(['id', 'title'])->values([1, 'uncommitted'])->run();

        self::assertSame(1, $driver->getTransactionLevel());

        // The request context ends without a commit (exception path).
        $store->destroy();

        // NB: MySQL's getTransactionLevel() calls getPDO() and would silently
        // reconnect a disconnected driver — assert the disconnect first and
        // prove the rollback through the data check below instead.
        self::assertFalse($driver->isConnected());

        // A fresh connection must see an empty table: the write was rolled back.
        $fresh = new DatabaseManager($this->config(), new PerContextConnectionSource(), new ArrayContextStore());
        $freshDatabase = $fresh->database();

        self::assertSame('0', (string)$freshDatabase->query('SELECT COUNT(*) FROM cycle_tx_smoke')->fetchColumn());

        $freshDatabase->getDriver()->execute('DROP TABLE cycle_tx_smoke');
    }

    /**
     * The fiber-safety regression, exercised against a real server database:
     * a cascade persist whose child mapper is created in the middle of
     * `EntityManager::run()` must commit atomically when the ORM runs inside
     * a fiber with the pooled connection source (the production setup).
     *
     * Before the FiberSafeContainerFactory fix, the child mapper resolution
     * ran in a temporary Spiral container fiber; the connection lease acquired
     * there was released the moment that fiber died — mid-transaction — and
     * the child INSERT failed with a foreign-key violation.
     */
    public function testCascadePersistInsideAFiberCommitsAtomicallyOnAServerDatabase(): void
    {
        $kernel = new KernelBuilder(new WebmanContextStore())->build(Sqlite::settings(
            // Required by the helper signature; the `database` section below
            // replaces it with the server driver.
            Sqlite::memoryDriver(),
            [
                'connection_source' => 'pooled',
                'database' => [
                    'default' => 'default',
                    'databases' => ['default' => ['connection' => 'server']],
                    'connections' => ['server' => $this->driverConfig()],
                ],
                'orm' => [
                    'mode' => 'annotated',
                    'entities' => [\dirname(__DIR__, 2) . '/Fixture/EntityRelation'],
                ],
            ]
        ));

        $registry = new RegistryResolver()->fresh($kernel->schemaFactory());
        self::assertNotNull($registry);
        new SyncTables()->run($registry);

        // Drop leftovers from previous runs so the counts below are exact.
        $database = $kernel->databaseManager()->database();
        $database->getDriver()->execute('DELETE FROM books');
        $database->getDriver()->execute('DELETE FROM authors');
        Context::destroy();

        $fiber = new Fiber(static function () use ($kernel): void {
            $author = new Author();
            $author->name = 'kirill';
            $author->addBook('webman-cycle-orm');

            $kernel->ormFactory()->entityManager()->persist($author)->run();
        });
        $fiber->start();

        Context::destroy();

        $fresh = $kernel->databaseManager()->database();
        self::assertSame('1', (string)$fresh->query('SELECT COUNT(*) FROM authors')->fetchColumn());
        self::assertSame('1', (string)$fresh->query('SELECT COUNT(*) FROM books')->fetchColumn());

        $fresh->getDriver()->execute('DROP TABLE books');
        $fresh->getDriver()->execute('DROP TABLE authors');
        Context::destroy();
    }

    private function config(): DatabaseConfig
    {
        $driver = (string)getenv('CYCLE_TEST_DRIVER');

        return new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => $driver]],
            'connections' => [$driver => $this->driverConfig()],
        ]);
    }

    private function driverConfig(): MySQLDriverConfig|PostgresDriverConfig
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
