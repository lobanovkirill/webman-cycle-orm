<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\Migrate\InitCommand;
use KLobanov\CycleOrm\Command\Migrate\MigrateCommand;
use KLobanov\CycleOrm\Command\Migrate\ReplayCommand;
use KLobanov\CycleOrm\Command\Migrate\RollbackCommand;
use KLobanov\CycleOrm\Command\Migrate\StatusCommand;
use KLobanov\CycleOrm\Tests\Fixture\MigrationFile;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(InitCommand::class)]
#[CoversClass(MigrateCommand::class)]
#[CoversClass(StatusCommand::class)]
#[CoversClass(RollbackCommand::class)]
#[CoversClass(ReplayCommand::class)]
final class MigrateCommandsTest extends CommandTestCase
{
    private string $migrationsDirectory;
    private string $namespace;

    protected function setUp(): void
    {
        $this->migrationsDirectory = Sqlite::freshDirectory('migrate-cmd-' . bin2hex(random_bytes(4)));
        $this->namespace = 'CmdMigrations' . bin2hex(random_bytes(4));
    }

    public function testFullMigrationLifecycle(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        // init
        $init = $this->runCommand(new InitCommand(), $kernel);
        self::assertSame(0, $init->getStatusCode());
        self::assertStringContainsString('successfully created', $init->getDisplay());
        self::assertTrue($kernel->databaseManager()->database()->table('cycle_orm_migrations')->exists());

        MigrationFile::create(
            $this->migrationsDirectory,
            $this->namespace,
            'CreateWidgets',
            'create_widgets',
            MigrationFile::widgetsBody()
        );

        // status: pending
        $status = $this->runCommand(new StatusCommand(), $kernel);
        self::assertSame(0, $status->getStatusCode());
        self::assertStringContainsString('create_widgets', $status->getDisplay());
        self::assertStringContainsString('not executed yet', $status->getDisplay());

        // migrate
        $migrate = $this->runCommand(new MigrateCommand(), $kernel);
        self::assertSame(0, $migrate->getStatusCode());
        self::assertStringContainsString('successfully executed', $migrate->getDisplay());
        self::assertTrue($kernel->databaseManager()->database()->table('widgets')->exists());

        // status: executed
        $status = $this->runCommand(new StatusCommand(), $kernel);
        // The pending marker is replaced by the execution timestamp.
        self::assertMatchesRegularExpression('/create_widgets.*\d{4}-\d{2}-\d{2}/s', $status->getDisplay());

        // rollback
        $rollback = $this->runCommand(new RollbackCommand(), $kernel);
        self::assertSame(0, $rollback->getStatusCode());
        self::assertStringContainsString('successfully rolled back', $rollback->getDisplay());
        self::assertFalse($kernel->databaseManager()->database()->table('widgets')->exists());

        // replay (down + up)
        $replay = $this->runCommand(new ReplayCommand(), $kernel);
        self::assertSame(0, $replay->getStatusCode());
        self::assertStringContainsString('Rolling back', $replay->getDisplay());
        self::assertTrue($kernel->databaseManager()->database()->table('widgets')->exists());
    }

    public function testMigrateWithoutMigrationsReportsNothingOutstanding(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new MigrateCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No outstanding migrations', $tester->getDisplay());
    }

    public function testOneAndAllOptions(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);
        $this->runCommand(new InitCommand(), $kernel);

        MigrationFile::create(
            $this->migrationsDirectory,
            $this->namespace,
            'CreateWidgets',
            'create_widgets',
            MigrationFile::widgetsBody(),
            '20240101.000000'
        );
        MigrationFile::create(
            $this->migrationsDirectory,
            $this->namespace,
            'CreateGadgets',
            'create_gadgets',
            MigrationFile::gadgetsBody(),
            '20240101.000001'
        );

        $db = $kernel->databaseManager()->database();

        // --one: only the first outstanding migration runs.
        $one = $this->runCommand(new MigrateCommand(), $kernel, ['--one' => true]);
        self::assertSame(0, $one->getStatusCode());
        self::assertTrue($db->table('widgets')->exists());
        self::assertFalse($db->table('gadgets')->exists());

        // Migrate the rest.
        $this->runCommand(new MigrateCommand(), $kernel);
        self::assertTrue($db->table('gadgets')->exists());

        // --all: replay every executed migration (down + up).
        $replay = $this->runCommand(new ReplayCommand(), $kernel, ['--all' => true]);
        self::assertSame(0, $replay->getStatusCode());
        self::assertTrue($db->table('widgets')->exists());
        self::assertTrue($db->table('gadgets')->exists());

        // --all: rollback everything.
        $rollback = $this->runCommand(new RollbackCommand(), $kernel, ['--all' => true]);
        self::assertSame(0, $rollback->getStatusCode());
        self::assertFalse($db->table('widgets')->exists());
        self::assertFalse($db->table('gadgets')->exists());
    }

    public function testRollbackWithoutExecutedMigrationsReportsNothingFound(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new RollbackCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No executed migrations', $tester->getDisplay());
    }
}
