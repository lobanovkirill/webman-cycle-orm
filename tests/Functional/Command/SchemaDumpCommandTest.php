<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\SchemaDumpCommand;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(SchemaDumpCommand::class)]
final class SchemaDumpCommandTest extends CommandTestCase
{
    public function testDumpsSchemaCacheFile(): void
    {
        $cacheFile = Sqlite::freshDirectory('dump-' . bin2hex(random_bytes(4))) . '/schema.php';
        $kernel = $this->kernel(schemaCache: $cacheFile);

        self::assertInstanceOf(CachedSchemaFactory::class, $kernel->schemaFactory());

        $tester = $this->runCommand(new SchemaDumpCommand(), $kernel);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Schema cache written', $tester->getDisplay());

        $schema = include $cacheFile;

        self::assertIsArray($schema);
        self::assertContains('user', array_keys($schema));
    }

    public function testFailsWithoutConfiguredSchemaCache(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new SchemaDumpCommand(), $kernel);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('orm.schema_cache is not configured', $tester->getDisplay());
    }
}
