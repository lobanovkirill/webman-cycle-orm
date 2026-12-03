<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Cycle;
use KLobanov\CycleOrm\Support\WebmanContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use support\Context;

/**
 * Covers the non-HTTP usage of the plugin: timers and custom Workerman
 * processes, where webman never ends the context itself and every iteration
 * must call {@see Cycle::destroyContext()} to release its database leases
 * deterministically.
 *
 * @internal
 */
#[CoversClass(Cycle::class)]
#[CoversClass(WebmanContextStore::class)]
final class NonHttpContextTest extends TestCase
{
    protected function setUp(): void
    {
        WebmanApp::boot();
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testRepeatedIterationsEachGetFreshLeaseAndHeap(): void
    {
        $drivers = [];
        $orms = [];

        // Three "timer ticks"; the first one creates the table.
        foreach (['tick-1', 'tick-2', 'tick-3'] as $i => $name) {
            try {
                $database = Cycle::database();

                if ($i === 0) {
                    $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');
                }

                $user = new User();
                $user->name = $name;

                Cycle::em()->persist($user)->run();

                $drivers[] = $database->getDriver();
                $orms[] = Cycle::orm();
            } finally {
                Cycle::destroyContext();
            }
        }

        // Every iteration worked on its own connection and its own ORM heap.
        self::assertNotSame($drivers[0], $drivers[1]);
        self::assertNotSame($drivers[1], $drivers[2]);
        self::assertNotSame($drivers[0], $drivers[2]);
        self::assertNotSame($orms[0], $orms[1]);
        self::assertNotSame($orms[1], $orms[2]);
        self::assertFalse($drivers[0]->isConnected());
        self::assertFalse($drivers[1]->isConnected());
        self::assertFalse($drivers[2]->isConnected());

        // All writes survived the iteration boundaries.
        try {
            $names = [];

            foreach (Cycle::orm()->getRepository(User::class)->findAll() as $user) {
                \assert($user instanceof User);
                $names[] = $user->name;
            }
        } finally {
            Cycle::destroyContext();
        }

        self::assertSame(['tick-1', 'tick-2', 'tick-3'], $names);
    }

    public function testLeaseLeaksAcrossIterationsWithoutDestroyContext(): void
    {
        $database = Cycle::database();
        $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');
        $driver = $database->getDriver();

        // The next "iteration" runs in the same context: the lease is reused
        // instead of being released — this is exactly the leak
        // Cycle::destroyContext() protects against.
        self::assertSame($driver, Cycle::database()->getDriver());
        self::assertTrue($driver->isConnected());

        Cycle::destroyContext();

        self::assertFalse($driver->isConnected());
        self::assertNotSame($driver, Cycle::database()->getDriver());
    }

    public function testOpenTransactionIsRolledBackAtIterationEnd(): void
    {
        $database = Cycle::database();
        $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');

        $driver = $database->getDriver();
        $driver->beginTransaction();
        $database->insert('users')->values(['name' => 'uncommitted'])->run();

        // The iteration ends without commit: destroyContext() must roll the
        // dangling transaction back while releasing the lease.
        Cycle::destroyContext();

        self::assertFalse($driver->isConnected());

        try {
            self::assertCount(
                0,
                Cycle::orm()->getRepository(User::class)->findAll(),
                'an uncommitted write must not survive the end of the iteration',
            );
        } finally {
            Cycle::destroyContext();
        }
    }

    public function testCustomProcessLoopPattern(): void
    {
        $iterations = 0;

        // The custom Workerman process pattern from the README: one context
        // per loop iteration, destroyed in a `finally` block.
        try {
            $database = Cycle::database();
            $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');
        } finally {
            Cycle::destroyContext();
        }

        while ($iterations < 3) {
            ++$iterations;

            try {
                $user = new User();
                $user->name = 'job-' . $iterations;

                Cycle::em()->persist($user)->run();
            } finally {
                Cycle::destroyContext();
            }
        }

        try {
            $found = Cycle::orm()->getRepository(User::class)->findAll();
        } finally {
            Cycle::destroyContext();
        }

        self::assertCount(3, $found);
    }
}
