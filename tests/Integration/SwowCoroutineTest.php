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
use Swow\Channel;
use Swow\Coroutine;
use Throwable;
use Workerman\Coroutine\Context as WorkermanContext;
use Workerman\Coroutine\Context\Swow as SwowContextDriver;

/**
 * The plugin stack under the Swow coroutine runtime: webman's context is
 * driven by `Workerman\Coroutine\Context\Swow` there, so leases must be
 * acquired and released with the coroutine lifecycle.
 *
 * Skipped unless ext-swow is loaded (`make test-swow`).
 *
 * @internal
 */
#[CoversClass(WebmanContextStore::class)]
final class SwowCoroutineTest extends TestCase
{
    protected function setUp(): void
    {
        if (!\extension_loaded('swow')) {
            self::markTestSkipped('ext-swow is not installed (run via `make test-swow`).');
        }
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testCascadePersistCommitsInsideASwowCoroutine(): void
    {
        $kernel = $this->kernel('swow-commit');
        $this->syncTables($kernel);

        $this->withContextDriver(SwowContextDriver::class, static function () use ($kernel): void {
            self::runCoroutine(static function () use ($kernel): void {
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

    public function testLeaseIsReleasedWhenTheCoroutineContextEnds(): void
    {
        $kernel = $this->kernel('swow-release', 'per-context');
        $this->syncTables($kernel);

        $holder = new stdClass();

        $this->withContextDriver(SwowContextDriver::class, static function () use ($kernel, $holder): void {
            self::runCoroutine(static function () use ($kernel, $holder): void {
                $holder->driver = $kernel->databaseManager()->database()->getDriver();
                $kernel->databaseManager()->database()->query('SELECT 1')->fetchColumn();

                // The deterministic context end for non-HTTP code (timers,
                // custom coroutines): Swow keys contexts by the coroutine
                // object in a WeakMap, so waiting for the garbage collector
                // would make the release timing non-deterministic — exactly
                // what Cycle::destroyContext() exists for.
                Context::destroy();
            });
        });

        \assert($holder->driver instanceof DriverInterface);

        // The per-context releaser disconnected the driver when the context ended.
        self::assertFalse($holder->driver->isConnected());
    }

    /**
     * `Swow\Coroutine::run()` only schedules the coroutine; the channel pop
     * suspends the calling coroutine until the child has finished, and the
     * child's exception (if any) is rethrown here.
     *
     * @param callable(): void $callback
     */
    private static function runCoroutine(callable $callback): void
    {
        $channel = new Channel(1);

        Coroutine::run(static function () use ($callback, $channel): void {
            try {
                $callback();
                $channel->push(true);
            } catch (Throwable $e) {
                $channel->push($e);
            }
        });

        $result = $channel->pop();

        if ($result instanceof Throwable) {
            throw $result;
        }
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
