<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use Cycle\Database\DatabaseProviderInterface;
use KLobanov\CycleOrm\Bootstrap;
use KLobanov\CycleOrm\Contract\MigrationFactoryInterface;
use KLobanov\CycleOrm\Contract\OrmFactoryInterface;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\Migrations\MigrationManager;
use KLobanov\CycleOrm\Orm\OrmFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use support\Container;
use support\Context;

/**
 * @internal
 */
#[CoversClass(Bootstrap::class)]
final class BootstrapTest extends TestCase
{
    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testKernelIsRegisteredAsContainerSingleton(): void
    {
        WebmanApp::boot();

        $kernel = Container::get(Kernel::class);

        self::assertInstanceOf(Kernel::class, $kernel);
        self::assertSame($kernel, Container::get(Kernel::class));
    }

    public function testContractsAndConcreteServicesAreRegistered(): void
    {
        WebmanApp::boot();

        self::assertInstanceOf(DatabaseManager::class, Container::get(DatabaseManager::class));
        self::assertSame(
            Container::get(DatabaseManager::class),
            Container::get(DatabaseProviderInterface::class)
        );

        self::assertInstanceOf(OrmFactory::class, Container::get(OrmFactory::class));
        self::assertSame(
            Container::get(OrmFactory::class),
            Container::get(OrmFactoryInterface::class)
        );

        self::assertInstanceOf(MigrationManager::class, Container::get(MigrationManager::class));
        self::assertSame(
            Container::get(MigrationManager::class),
            Container::get(MigrationFactoryInterface::class)
        );
    }

    public function testRebootBuildsAFreshKernel(): void
    {
        WebmanApp::boot();
        $first = Container::get(Kernel::class);

        WebmanApp::boot();
        $second = Container::get(Kernel::class);

        self::assertNotSame($first, $second);
    }
}
