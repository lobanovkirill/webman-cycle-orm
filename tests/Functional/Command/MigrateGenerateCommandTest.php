<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\Migrate\GenerateCommand;
use KLobanov\CycleOrm\Command\Migrate\MigrateCommand;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(GenerateCommand::class)]
final class MigrateGenerateCommandTest extends CommandTestCase
{
    private string $migrationsDirectory;

    protected function setUp(): void
    {
        $this->migrationsDirectory = Sqlite::freshDirectory(
            'generate-cmd-' . bin2hex(random_bytes(4))
        );
    }

    public function testGeneratesMigrationFromSchemaDiff(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new GenerateCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Detecting schema changes', $tester->getDisplay());
        self::assertStringContainsString('Migrations were successfully generated', $tester->getDisplay());

        $files = glob($this->migrationsDirectory . '/*.php');
        self::assertNotEmpty($files);

        // The generated migration applies cleanly.
        $migrate = $this->runCommand(new MigrateCommand(), $kernel);
        self::assertSame(0, $migrate->getStatusCode());
        self::assertTrue($kernel->databaseManager()->database()->table('users')->exists());
        self::assertTrue($kernel->databaseManager()->database()->table('posts')->exists());
    }

    public function testSplitGeneratesOneFilePerChangedTable(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new GenerateCommand(), $kernel, ['--split' => true]);

        self::assertSame(0, $tester->getStatusCode());

        // users + posts — a separate migration file each.
        self::assertGreaterThanOrEqual(2, \count((array)glob($this->migrationsDirectory . '/*.php')));
    }

    public function testRunOptionExecutesTheGeneratedMigration(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $tester = $this->runCommand(new GenerateCommand(), $kernel, ['--run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertTrue($kernel->databaseManager()->database()->table('users')->exists());
    }

    public function testRefusesToGenerateWhileAMigrationIsPending(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        // First pass generates (and leaves) a pending migration.
        $this->runCommand(new GenerateCommand(), $kernel);

        // Second pass must refuse instead of diffing against a half-migrated database.
        $second = $this->runCommand(new GenerateCommand(), $kernel);

        self::assertSame(1, $second->getStatusCode());
        self::assertStringContainsString('Outstanding migrations found', $second->getDisplay());
    }

    public function testFailsInArraySchemaMode(): void
    {
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory, ormMode: 'array');

        $tester = $this->runCommand(new GenerateCommand(), $kernel);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('annotated schema mode', $tester->getDisplay());
    }
}
