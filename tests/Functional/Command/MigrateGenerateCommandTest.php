<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use Cycle\Database\Table;
use KLobanov\CycleOrm\Command\Migrate\GenerateCommand;
use KLobanov\CycleOrm\Command\Migrate\MigrateCommand;
use KLobanov\CycleOrm\Command\SyncCommand;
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

        // The BelongsTo relation produced a foreign key on posts.user_id.
        $posts = $kernel->databaseManager()->database()->table('posts');
        \assert($posts instanceof Table);
        self::assertTrue($posts->getSchema()->hasForeignKey(['user_id']));
    }

    public function testGeneratesDropColumnMigrationForLegacyColumns(): void
    {
        // Regression: after an entity loses a column, the generated migration
        // must drop it from the already-existing table (the diff used to be
        // "additive only" because ResetTables ran before tables were linked).
        $kernel = $this->kernel(migrationsDirectory: $this->migrationsDirectory);

        $sync = $this->runCommand(new SyncCommand(), $kernel, ['--force' => true]);
        self::assertSame(0, $sync->getStatusCode());

        $db = $kernel->databaseManager()->database();
        $users = $db->table('users');
        \assert($users instanceof Table);
        $schema = $users->getSchema();
        $schema->string('legacy_column')->nullable(true);
        $schema->save();
        self::assertTrue($users->getSchema()->hasColumn('legacy_column'));

        $tester = $this->runCommand(new GenerateCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());

        $files = glob($this->migrationsDirectory . '/*.php');
        self::assertNotEmpty($files);
        \assert(\is_array($files));

        $migration = implode('', array_map(
            static fn (string $file): string => (string)file_get_contents($file),
            $files
        ));
        self::assertStringContainsString("dropColumn('legacy_column')", $migration);

        // The generated migration applies cleanly and removes the column.
        $migrate = $this->runCommand(new MigrateCommand(), $kernel);
        self::assertSame(0, $migrate->getStatusCode());
        self::assertFalse($users->getSchema()->hasColumn('legacy_column'));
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
