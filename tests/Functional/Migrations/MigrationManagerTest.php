<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Migrations;

use Cycle\Migrations\State;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Migrations\MigrationManager;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\MigrationFile;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MigrationManager::class)]
final class MigrationManagerTest extends TestCase
{
    private string $directory;
    private string $namespace;
    private Kernel $kernel;
    private MigrationManager $manager;

    protected function setUp(): void
    {
        $this->directory = Sqlite::freshDirectory('migrations-' . bin2hex(random_bytes(4)));
        $this->namespace = 'TestMigrations' . bin2hex(random_bytes(4));

        $this->kernel = new KernelBuilder(new ArrayContextStore())->build(Sqlite::settings(
            Sqlite::fileDriver('migrations-db-' . bin2hex(random_bytes(4))),
            [
                'migrations' => [
                    'directory' => $this->directory,
                    'table' => 'cycle_orm_migrations',
                    'namespace' => $this->namespace,
                    'safe' => true,
                ],
            ]
        ));

        $manager = $this->kernel->migrations();
        \assert($manager instanceof MigrationManager);

        $this->manager = $manager;
    }

    protected function tearDown(): void
    {
        Sqlite::removeDirectory(\dirname($this->directory));
    }

    public function testConfigureCreatesTrackingTable(): void
    {
        self::assertFalse($this->manager->isConfigured());

        $this->manager->configure();

        self::assertTrue($this->manager->isConfigured());
        self::assertTrue($this->kernel->databaseManager()->database()->table('cycle_orm_migrations')->exists());
    }

    public function testMigrateUpAndDown(): void
    {
        $this->manager->configure();

        MigrationFile::create(
            $this->directory,
            $this->namespace,
            'CreateWidgets',
            'create_widgets',
            MigrationFile::widgetsBody()
        );

        $migration = $this->manager->migrator()->run();

        self::assertNotNull($migration);
        self::assertSame(State::STATUS_EXECUTED, $migration->getState()->getStatus());
        self::assertTrue($this->kernel->databaseManager()->database()->table('widgets')->exists());

        $rolledBack = $this->manager->migrator()->rollback();

        self::assertNotNull($rolledBack);
        self::assertFalse($this->kernel->databaseManager()->database()->table('widgets')->exists());
    }

    public function testEnsureDirectoryCreatesTheMigrationsDirectory(): void
    {
        $directory = sys_get_temp_dir() . '/webman-cycle-orm-tests/ensure-' . bin2hex(random_bytes(4)) . '/nested';

        $kernel = new KernelBuilder(new ArrayContextStore())->build(Sqlite::settings(
            Sqlite::memoryDriver(),
            ['migrations' => ['directory' => $directory, 'namespace' => $this->namespace]]
        ));

        $manager = $kernel->migrations();
        \assert($manager instanceof MigrationManager);

        $manager->ensureDirectory();

        self::assertDirectoryExists($directory);

        Sqlite::removeDirectory(\dirname($directory));
    }
}
