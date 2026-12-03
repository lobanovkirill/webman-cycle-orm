<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Schema\Generator\SyncTables;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\WebmanContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;
use support\Context;
use Workerman\Coroutine\Context as WorkermanContext;
use Workerman\Coroutine\Context\Swoole as SwooleContextDriver;

/**
 * The plugin stack under the Swoole coroutine runtime: webman's context is
 * driven by `Workerman\Coroutine\Context\Swoole` there, so leases must be
 * acquired and released with the coroutine lifecycle.
 *
 * Skipped unless ext-swoole is loaded (`make test-swoole`).
 *
 * @internal
 */
#[CoversClass(WebmanContextStore::class)]
final class SwooleCoroutineTest extends TestCase
{
    protected function setUp(): void
    {
        if (!\extension_loaded('swoole')) {
            self::markTestSkipped('ext-swoole is not installed (run via `make test-swoole`).');
        }
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testCascadePersistCommitsInsideASwooleCoroutine(): void
    {
        $kernel = $this->kernel('swoole-commit');
        $this->syncTables($kernel);

        $this->withContextDriver(SwooleContextDriver::class, static function () use ($kernel): void {
            \Swoole\Coroutine\run(static function () use ($kernel): void {
                $author = new Author();
                $author->name = 'kirill';
                $author->addBook('webman-cycle-orm');

                $kernel->ormFactory()->entityManager()->persist($author)->run();
            });
        });

        // A fresh context must see both rows: the transaction was committed
        // and the lease was released when the coroutine ended.
        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM authors')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM books')->fetchColumn());
    }

    public function testLeaseIsReleasedWhenTheCoroutineEnds(): void
    {
        $kernel = $this->kernel('swoole-release', 'per-context');
        $this->syncTables($kernel);

        $holder = new stdClass();

        $this->withContextDriver(SwooleContextDriver::class, static function () use ($kernel, $holder): void {
            \Swoole\Coroutine\run(static function () use ($kernel, $holder): void {
                $holder->driver = $kernel->databaseManager()->database()->getDriver();
                $kernel->databaseManager()->database()->query('SELECT 1')->fetchColumn();
            });
        });

        \assert($holder->driver instanceof DriverInterface);

        // The per-context releaser disconnects the driver as the coroutine's
        // context is destroyed at coroutine exit.
        self::assertFalse($holder->driver->isConnected());
    }

    private function withContextDriver(string $driver, callable $callback): void
    {
        // `Workerman\Coroutine\Context::initDriver()` memoizes the driver on
        // first load (`??=`), so switching runtimes inside one PHP process
        // requires setting the driver property directly — and restoring it,
        // so the other suites keep the default Fiber driver.
        $property = new ReflectionProperty(WorkermanContext::class, 'driver');
        $previous = $property->getValue();
        $property->setValue(null, $driver);

        try {
            $callback();
        } finally {
            $property->setValue(null, $previous);
        }
    }

    private function kernel(string $name, string $connectionSource = 'pooled'): Kernel
    {
        return new KernelBuilder(new WebmanContextStore())->build(Sqlite::settings(
            new SQLiteDriverConfig(
                connection: new FileConnectionConfig(
                    Sqlite::freshDirectory($name . '-' . bin2hex(random_bytes(4))) . '/database.sqlite'
                ),
            ),
            [
                'connection_source' => $connectionSource,
                'orm' => [
                    'mode' => 'annotated',
                    'entities' => [\dirname(__DIR__) . '/Fixture/EntityRelation'],
                ],
            ]
        ));
    }

    private function syncTables(Kernel $kernel): void
    {
        $registry = new RegistryResolver()->resolve($kernel->schemaFactory());

        self::assertNotNull($registry);

        new SyncTables()->run($registry);

        Context::destroy();
    }
}
