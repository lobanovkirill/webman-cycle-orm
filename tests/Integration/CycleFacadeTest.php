<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Cycle;
use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use support\Context;

/**
 * @internal
 */
#[CoversClass(Cycle::class)]
final class CycleFacadeTest extends TestCase
{
    protected function setUp(): void
    {
        WebmanApp::boot();
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testKernelAndDatabaseResolveThroughTheContainer(): void
    {
        self::assertSame(Cycle::kernel(), Cycle::kernel());
        self::assertSame('default', Cycle::database()->getName());

        $database = Cycle::database();
        $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');

        $user = new User();
        $user->name = 'kirill';

        Cycle::em()->persist($user)->run();

        self::assertGreaterThan(0, $user->id);

        $found = Cycle::orm()->getRepository(User::class)->findByPK($user->id);

        self::assertInstanceOf(User::class, $found);
        self::assertSame('kirill', $found->name);
    }

    public function testRequestEndReleasesConnectionsAndHeaps(): void
    {
        $database = Cycle::database();
        $driver = $database->getDriver();
        $orm = Cycle::orm();

        $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');

        // Simulate the end of the request/coroutine.
        Context::destroy();

        self::assertFalse($driver->isConnected());

        // The next "request" gets a fresh lease and a fresh ORM heap.
        $nextDatabase = Cycle::database();
        $nextOrm = Cycle::orm();

        self::assertNotSame($driver, $nextDatabase->getDriver());
        self::assertNotSame($orm, $nextOrm);

        $found = $nextOrm->getRepository(User::class)->findByPK(1);

        // The table created in the previous "request" still exists.
        self::assertTrue($nextDatabase->table('users')->exists());
    }

    public function testDestroyContextReleasesLeasesDeterministically(): void
    {
        $database = Cycle::database();
        $driver = $database->getDriver();

        $database->execute('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))');

        // The timer / custom-process pattern: end the context explicitly
        // instead of waiting for webman's request lifecycle.
        Cycle::destroyContext();

        self::assertFalse($driver->isConnected());

        // The next "iteration" gets a fresh lease.
        self::assertNotSame($driver, Cycle::database()->getDriver());
    }
}
