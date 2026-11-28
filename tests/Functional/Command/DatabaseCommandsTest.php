<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\Database\ListCommand;
use KLobanov\CycleOrm\Command\Database\TableCommand;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(ListCommand::class)]
#[CoversClass(TableCommand::class)]
final class DatabaseCommandsTest extends CommandTestCase
{
    public function testDbListShowsTablesAndRecordCounts(): void
    {
        $kernel = $this->kernel();
        $database = $kernel->databaseManager()->database();
        $database->execute('CREATE TABLE samples (id INTEGER PRIMARY KEY)');
        $database->execute('INSERT INTO samples (id) VALUES (1), (2), (3)');

        $tester = $this->runCommand(new ListCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('connected', $tester->getDisplay());
        self::assertStringContainsString('samples', $tester->getDisplay());
        self::assertStringContainsString('3', $tester->getDisplay());
    }

    public function testDbListWithUnknownDatabaseFails(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new ListCommand(), $kernel, ['db' => 'missing']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Undefined database', $tester->getDisplay());
    }

    public function testDbTableDescribesColumnsIndexesAndForeignKeys(): void
    {
        $kernel = $this->kernel();
        $database = $kernel->databaseManager()->database();
        $database->execute('CREATE TABLE authors (id INTEGER PRIMARY KEY, name VARCHAR(255) NOT NULL)');
        $database->execute('CREATE UNIQUE INDEX authors_name_idx ON authors (name)');
        $database->execute(
            'CREATE TABLE books (id INTEGER PRIMARY KEY, author_id INTEGER REFERENCES authors (id))'
        );

        $tester = $this->runCommand(new TableCommand(), $kernel, ['table' => 'books']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Columns of', $tester->getDisplay());
        self::assertStringContainsString('author_id', $tester->getDisplay());
        self::assertStringContainsString('Foreign Keys of', $tester->getDisplay());
        self::assertStringContainsString('authors', $tester->getDisplay());

        $indexes = $this->runCommand(new TableCommand(), $kernel, ['table' => 'authors']);

        self::assertStringContainsString('Indexes of', $indexes->getDisplay());
        self::assertStringContainsString('UNIQUE INDEX', $indexes->getDisplay());
    }

    public function testDbTableWithMissingTableFails(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new TableCommand(), $kernel, ['table' => 'missing']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('does not exist', $tester->getDisplay());
    }
}
