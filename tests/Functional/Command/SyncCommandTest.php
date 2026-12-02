<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use Cycle\Database\Table;
use KLobanov\CycleOrm\Command\SyncCommand;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(SyncCommand::class)]
final class SyncCommandTest extends CommandTestCase
{
    public function testFailsInArraySchemaMode(): void
    {
        $kernel = $this->kernel(ormMode: 'array');

        $tester = $this->runCommand(new SyncCommand(), $kernel, ['--force' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('annotated schema mode', $tester->getDisplay());
    }

    public function testDryRunPrintsPlannedChangesWithoutTouchingTheDatabase(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new SyncCommand(), $kernel, ['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('create  users', $tester->getDisplay());
        self::assertStringContainsString('Dry run', $tester->getDisplay());
        self::assertFalse($kernel->databaseManager()->database()->table('users')->exists());
    }

    public function testForceCreatesTablesAndSecondRunReportsInSync(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new SyncCommand(), $kernel, ['--force' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Done.', $tester->getDisplay());
        self::assertTrue($kernel->databaseManager()->database()->table('users')->exists());
        self::assertTrue($kernel->databaseManager()->database()->table('posts')->exists());

        // Already in sync — no changes, no questions asked.
        $second = $this->runCommand(new SyncCommand(), $kernel);

        self::assertSame(0, $second->getStatusCode());
        self::assertStringContainsString('in sync', $second->getDisplay());
    }

    public function testSyncDropsLegacyColumns(): void
    {
        // Regression: the sync must also shrink tables (ResetTables in the
        // compilation pipeline makes dropped columns visible to the diff).
        $kernel = $this->kernel();

        $first = $this->runCommand(new SyncCommand(), $kernel, ['--force' => true]);
        self::assertSame(0, $first->getStatusCode());

        $db = $kernel->databaseManager()->database();
        $users = $db->table('users');
        \assert($users instanceof Table);
        $schema = $users->getSchema();
        $schema->string('legacy_column')->nullable(true);
        $schema->save();
        self::assertTrue($users->getSchema()->hasColumn('legacy_column'));

        $second = $this->runCommand(new SyncCommand(), $kernel, ['--force' => true]);

        self::assertSame(0, $second->getStatusCode());
        self::assertStringContainsString('alter   users', $second->getDisplay());
        self::assertFalse($users->getSchema()->hasColumn('legacy_column'));
    }
}
