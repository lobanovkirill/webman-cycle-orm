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

    public function testRollbackWithoutExecutedMigrationsReportsNothingFound(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new RollbackCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No executed migrations', $tester->getDisplay());
    }
}
