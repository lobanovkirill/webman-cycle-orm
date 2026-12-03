<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
use KLobanov\CycleOrm\Tests\Fixture\ServerDatabase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the non-HTTP usage of the plugin: timers and custom Workerman
 * processes, where webman never ends the context itself and every iteration
 * must end it explicitly — `Cycle::destroyContext()`, i.e.
 * `ContextStoreInterface::destroy()` — to release its database leases
 * deterministically.
 *
 * Every scenario runs on the fiber / Swoole / Swow runtimes, on SQLite or on
 * a server database, with any connection strategy: the default is
 * `per-context` (the release is observable as a disconnected driver), the
 * CYCLE_TEST_CONNECTION_SOURCE env switches the whole test to `pooled` or
 * `process-shared`; assertions that only hold for `per-context` are
 * conditioned accordingly.
 *
 * @internal
 */
final class NonHttpContextTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'Entity';

    #[DataProvider('runtimes')]
    public function testRepeatedIterationsEachGetFreshLeaseAndHeap(string $runtime): void
    {
        $source = self::connectionSource();
        $kernel = $this->buildKernel(self::ENTITIES, 'non-http-iterations-' . $runtime, $source);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'posts', 'users');

        $drivers = [];
        $orms = [];

        // Three "timer ticks" in a row; each ends its own context.
        $this->runInRuntime($runtime, static function () use ($kernel, &$drivers, &$orms): void {
            foreach (['tick-1', 'tick-2', 'tick-3'] as $name) {
                try {
                    $user = new User();
                    $user->name = $name;

                    $kernel->ormFactory()->entityManager()->persist($user)->run();

                    $drivers[] = $kernel->databaseManager()->database()->getDriver();
                    $orms[] = $kernel->ormFactory()->orm();
                } finally {
                    $kernel->contextStore()->destroy();
                }
            }
        });

        // Heap isolation holds for every connection strategy: each iteration
        // got a fresh ORM clone.
        self::assertNotSame($orms[0], $orms[1]);
        self::assertNotSame($orms[1], $orms[2]);

        if ($source === 'per-context') {
            // Only per-context guarantees a brand-new, fully closed
            // connection per iteration; pooled/process-shared reuse handles.
            self::assertNotSame($drivers[0], $drivers[1]);
            self::assertNotSame($drivers[1], $drivers[2]);
            self::assertNotSame($drivers[0], $drivers[2]);
            self::assertFalse($drivers[0]->isConnected());
            self::assertFalse($drivers[1]->isConnected());
            self::assertFalse($drivers[2]->isConnected());
        }

        // All writes survived the iteration boundaries.
        self::assertSame(
            '3',
            (string)$kernel->databaseManager()->database()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        );
    }

    #[DataProvider('runtimes')]
    public function testLeaseLeaksAcrossIterationsWithoutDestroyContext(string $runtime): void
    {
        $source = self::connectionSource();
        $kernel = $this->buildKernel(self::ENTITIES, 'non-http-leak-' . $runtime, $source);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'posts', 'users');

        $this->runInRuntime($runtime, static function () use ($kernel, $source): void {
            $database = $kernel->databaseManager()->database();
            $database->query('SELECT COUNT(*) FROM users');

            $driver = $database->getDriver();

            // The next "iteration" runs in the same context: the lease is
            // reused instead of being released — this is exactly the leak
            // Cycle::destroyContext() protects against.
            self::assertSame($driver, $kernel->databaseManager()->database()->getDriver());
            self::assertTrue($driver->isConnected());

            $kernel->contextStore()->destroy();

            if ($source === 'per-context') {
                self::assertFalse($driver->isConnected());
                self::assertNotSame($driver, $kernel->databaseManager()->database()->getDriver());
            } else {
                // `pooled` returns the connection to the pool, `process-shared`
                // keeps it on the process: the handle stays connected either
                // way, but the lease itself is closed.
                self::assertTrue($driver->isConnected());
            }
        });
    }

    #[DataProvider('runtimes')]
    public function testOpenTransactionIsRolledBackAtIterationEnd(string $runtime): void
    {
        $source = self::connectionSource();
        $kernel = $this->buildKernel(self::ENTITIES, 'non-http-rollback-' . $runtime, $source);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'posts', 'users');

        $this->runInRuntime($runtime, static function () use ($kernel, $source): void {
            $database = $kernel->databaseManager()->database();
            $driver = $database->getDriver();

            $driver->beginTransaction();
            $database->insert('users')->values(['name' => 'uncommitted'])->run();

            // The iteration ends without commit: ending the context must roll
            // the dangling transaction back while releasing the lease.
            $kernel->contextStore()->destroy();

            if ($source === 'per-context') {
                self::assertFalse($driver->isConnected());
            }
        });

        self::assertSame(
            '0',
            (string)$kernel->databaseManager()->database()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        );
    }

    #[DataProvider('runtimes')]
    public function testCustomProcessLoopPattern(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'non-http-loop-' . $runtime, self::connectionSource());
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'posts', 'users');

        // The custom Workerman process pattern from the README: one context
        // per loop iteration, destroyed in a `finally` block.
        for ($iteration = 1; $iteration <= 3; ++$iteration) {
            $this->runInRuntime($runtime, static function () use ($kernel, $iteration): void {
                try {
                    $user = new User();
                    $user->name = 'job-' . $iteration;

                    $kernel->ormFactory()->entityManager()->persist($user)->run();
                } finally {
                    $kernel->contextStore()->destroy();
                }
            });
        }

        self::assertSame(
            '3',
            (string)$kernel->databaseManager()->database()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        );
    }

    /**
     * The strategy under test: the env override when present, `per-context`
     * otherwise — its lease release is directly observable (the driver
     * disconnects), which is the subject of this test.
     */
    private static function connectionSource(): string
    {
        return ServerDatabase::connectionSource() ?? 'per-context';
    }
}
