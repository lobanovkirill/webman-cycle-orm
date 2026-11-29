<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Migrations;

use Cycle\Database\DatabaseProviderInterface;
use InvalidArgumentException;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Migrations\MigrationManager;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(MigrationManager::class)]
final class MigrationManagerConfigTest extends TestCase
{
    public function testMissingDirectoryThrows(): void
    {
        $manager = new MigrationManager(
            $this->createMock(DatabaseProviderInterface::class),
            new DatabaseConfig([]),
            []
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('migrations.directory');

        $manager->config();
    }

    public function testConfigDefaults(): void
    {
        $directory = Sqlite::freshDirectory('migrations-config');
        $manager = new MigrationManager(
            $this->createMock(DatabaseProviderInterface::class),
            new DatabaseConfig([]),
            ['directory' => $directory]
        );

        $config = $manager->config();

        self::assertSame($directory, $config->getDirectory());
        self::assertSame('cycle_orm_migrations', $config->getTable());
        self::assertSame('Database\Migrations', $config->getNamespace());
        self::assertFalse($config->isSafe());
    }

    public function testConfigIsMemoized(): void
    {
        $manager = new MigrationManager(
            $this->createMock(DatabaseProviderInterface::class),
            new DatabaseConfig([]),
            ['directory' => sys_get_temp_dir() . '/webman-cycle-orm-tests/migrations']
        );

        self::assertSame($manager->config(), $manager->config());
    }

    public function testEnsureDirectoryCreatesMissingDirectory(): void
    {
        $directory = sys_get_temp_dir() . '/webman-cycle-orm-tests/ensure-dir/' . bin2hex(random_bytes(4));

        $manager = new MigrationManager(
            $this->createMock(DatabaseProviderInterface::class),
            new DatabaseConfig([]),
            ['directory' => $directory]
        );

        $manager->ensureDirectory();

        self::assertDirectoryExists($directory);

        Sqlite::removeDirectory(\dirname($directory));
    }
}
