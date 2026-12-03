<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use Cycle\ORM\Select\Repository as SelectRepository;
use Cycle\Schema\Generator\SyncTables;
use Fiber;
use InvalidArgumentException;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\WebmanContextStore;
use KLobanov\CycleOrm\Tests\Fixture\ServerDatabase;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use support\Context;
use Swow\Channel;
use Swow\Coroutine;
use Throwable;
use Workerman\Coroutine\Context as WorkermanContext;
use Workerman\Coroutine\Context\Swoole as SwooleContextDriver;
use Workerman\Coroutine\Context\Swow as SwowContextDriver;

/**
 * Base class for tests that exercise the ORM (relations, inheritance) inside
 * a real execution runtime — plain fiber, Swoole or Swow coroutine — on top
 * of the webman context store, against SQLite or a server database.
 *
 * Every test follows the same lifecycle:
 *
 *  1. {@see buildKernel()} assembles the plugin kernel over a fresh SQLite
 *     file, or over the server database when the CYCLE_TEST_* env is set
 *     ({@see ServerDatabase}).
 *  2. The write phase runs inside {@see runInRuntime()} — this is the
 *     coroutine-safety-critical part: leases and ORM heaps must bind to the
 *     coroutine's context.
 *  3. `Context::destroy()` ends the context, proving the lease was released
 *     by commit, not by a mid-run rollback.
 *  4. Assertions run in a fresh context: raw counts through a fresh
 *     connection and object-graph checks through a fresh ORM heap.
 *
 * The Swoole/Swow runtimes skip themselves when the extension is absent
 * (`make test-swoole` / `make test-swow` provide them).
 */
abstract class CoroutineOrmTestCase extends TestCase
{
    protected function tearDown(): void
    {
        Context::destroy();
    }

    /**
     * @return iterable<string, array{string}>
     */
    final public static function runtimes(): iterable
    {
        yield 'fiber' => ['fiber'];
        yield 'swoole' => ['swoole'];
        yield 'swow' => ['swow'];
    }

    /**
     * Builds the plugin kernel over the given fixture entity directory
     * (relative to tests/Fixture), backed by a fresh SQLite file or by the
     * env-configured server database.
     *
     * The connection strategy defaults to `pooled`; the
     * CYCLE_TEST_CONNECTION_SOURCE env overrides it (see
     * {@see ServerDatabase::connectionSource()}), an explicit argument
     * overrides both.
     */
    protected function buildKernel(string $entities, string $name, ?string $connectionSource = null): Kernel
    {
        $connectionSource ??= ServerDatabase::connectionSource() ?? 'pooled';

        $overrides = [
            'connection_source' => $connectionSource,
            'orm' => [
                'mode' => 'annotated',
                'entities' => [\dirname(__DIR__) . '/Fixture/' . $entities],
            ],
        ];

        if (ServerDatabase::isConfigured()) {
            // Required by the helper signature; the `database` section below
            // replaces it with the server driver.
            $driver = Sqlite::memoryDriver();
            $overrides['database'] = [
                'default' => 'default',
                'databases' => ['default' => ['connection' => 'server']],
                'connections' => ['server' => ServerDatabase::driverConfig()],
            ];
        } else {
            $driver = new SQLiteDriverConfig(
                connection: new FileConnectionConfig(
                    Sqlite::freshDirectory($name . '-' . bin2hex(random_bytes(4))) . '/database.sqlite'
                ),
            );
        }

        return new KernelBuilder(new WebmanContextStore())->build(Sqlite::settings($driver, $overrides));
    }

    protected function syncTables(Kernel $kernel): void
    {
        $registry = new RegistryResolver()->fresh($kernel->schemaFactory());

        self::assertNotNull($registry);

        new SyncTables()->run($registry);

        // SyncTables leased a connection in the *current* (non-coroutine)
        // context; end it so every test phase starts from a clean context.
        Context::destroy();
    }

    /**
     * Removes leftovers of previous runs. No-op on SQLite (every test gets a
     * fresh file); required against a server database, where tables and their
     * auto-increment counters survive between runs. Tables must be listed in
     * FK-safe order (children first).
     */
    protected function cleanTables(Kernel $kernel, string ...$tables): void
    {
        if (!ServerDatabase::isConfigured()) {
            return;
        }

        $driver = $kernel->databaseManager()->database()->getDriver();

        foreach ($tables as $table) {
            $driver->execute('DELETE FROM ' . $table);
        }

        Context::destroy();
    }

    /**
     * `RepositoryInterface` does not declare `select()`; the runtime
     * repository produced by the ORM is always a {@see SelectRepository}.
     * Static so the runtime closures (which are `static`) can use it.
     *
     * @template T of object
     * @param class-string<T> $entity
     * @return Select<T>
     */
    protected static function select(ORMInterface $orm, string $entity): Select
    {
        /** @var SelectRepository<T> $repository */
        $repository = $orm->getRepository($entity);

        return $repository->select();
    }

    /**
     * Runs the write/read phase inside the requested runtime. Exceptions
     * thrown by the body propagate to the test.
     *
     * @param callable(): void $body
     */
    protected function runInRuntime(string $runtime, callable $body): void
    {
        match ($runtime) {
            'fiber' => $this->runInFiber($body),
            'swoole' => $this->runInSwoole($body),
            'swow' => $this->runInSwow($body),
            default => throw new InvalidArgumentException("Unknown runtime `{$runtime}`."),
        };
    }

    /**
     * @param callable(): void $body
     */
    private function runInFiber(callable $body): void
    {
        $fiber = new Fiber($body);
        $fiber->start();
    }

    /**
     * @param callable(): void $body
     */
    private function runInSwoole(callable $body): void
    {
        if (!\extension_loaded('swoole')) {
            self::markTestSkipped('ext-swoole is not installed (run via `make test-swoole`).');
        }

        $this->withContextDriver(
            SwooleContextDriver::class,
            static fn () => \Swoole\Coroutine\run($body),
        );
    }

    /**
     * @param callable(): void $body
     */
    private function runInSwow(callable $body): void
    {
        if (!\extension_loaded('swow')) {
            self::markTestSkipped('ext-swow is not installed (run via `make test-swow`).');
        }

        $this->withContextDriver(
            SwowContextDriver::class,
            static fn () => self::runSwowCoroutine($body),
        );
    }

    /**
     * `Swow\Coroutine::run()` only schedules the coroutine; the channel pop
     * suspends the calling coroutine until the child has finished, and the
     * child's exception (if any) is rethrown here.
     *
     * @param callable(): void $callback
     */
    private static function runSwowCoroutine(callable $callback): void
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
}
