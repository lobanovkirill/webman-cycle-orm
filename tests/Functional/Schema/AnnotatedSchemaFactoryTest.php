<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Schema;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\Database\Table;
use Cycle\ORM\SchemaInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\Schema\AnnotatedSchemaFactory;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Entity\Post;
use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
use KLobanov\CycleOrm\Tests\Fixture\EntityFk\City;
use KLobanov\CycleOrm\Tests\Fixture\EntityJti\Invoice as JtiInvoice;
use KLobanov\CycleOrm\Tests\Fixture\EntitySti\Person as StiPerson;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversClass(AnnotatedSchemaFactory::class)]
#[CoversClass(CachedSchemaFactory::class)]
final class AnnotatedSchemaFactoryTest extends TestCase
{
    private const string ENTITY_DIR = __DIR__ . '/../../Fixture/Entity';

    public function testCompilesSchemaFromAnnotatedEntities(): void
    {
        $factory = $this->factory();

        $schema = $factory->build();

        self::assertContains('user', $schema->getRoles());
        self::assertContains('post', $schema->getRoles());
        self::assertSame('users', $schema->define('user', SchemaInterface::TABLE));
        self::assertSame(User::class, $schema->define('user', SchemaInterface::ENTITY));
    }

    public function testRegistryDeclaresTablesForSync(): void
    {
        $registry = $this->factory()->registry();

        self::assertTrue($registry->hasTable($registry->getEntity(User::class)));
        self::assertTrue($registry->hasTable($registry->getEntity(Post::class)));
    }

    public function testRegistryDetectsColumnsDroppedFromAnEntity(): void
    {
        // Regression: ResetTables must clear the introspected table state,
        // otherwise columns removed from an entity never show up as "dropped"
        // and generated migrations silently skip them.
        $dbal = $this->fileDbal('annotated-drop-' . bin2hex(random_bytes(4)));
        $db = $dbal->database('default');

        $table = $db->table('users');
        \assert($table instanceof Table);
        $schema = $table->getSchema();
        $schema->primary('id');
        $schema->string('name');
        $schema->string('legacy_column')->nullable(true);
        $schema->save();

        $registry = new AnnotatedSchemaFactory($dbal, [self::ENTITY_DIR])->freshRegistry();

        $users = $registry->getTableSchema($registry->getEntity(User::class));
        $dropped = array_map(
            static fn ($column): string => $column->getName(),
            $users->getComparator()->droppedColumns()
        );

        self::assertContains('legacy_column', $dropped);
        self::assertTrue($users->getComparator()->hasChanges());
    }

    public function testRegistryDeclaresRelationForeignKeysAndIndexes(): void
    {
        // RenderRelations must declare the BelongsTo FK/index (fkCreate and
        // indexCreate default to true) in the posts table.
        $registry = $this->factory()->registry();

        $posts = $registry->getTableSchema($registry->getEntity(Post::class));

        $foreignKeys = [];
        foreach ($posts->getForeignKeys() as $fk) {
            $foreignKeys[] = $fk->getColumns();
        }

        self::assertContains(['user_id'], $foreignKeys);

        $indexes = [];
        foreach ($posts->getIndexes() as $index) {
            $indexes[] = $index->getColumns();
        }

        self::assertContains(['user_id'], $indexes);
    }

    public function testRegistryDeclaresEntityTableIndexes(): void
    {
        // MergeIndexes must run after ResetTables: entity-level #[Index]
        // annotations are written straight into the table schema.
        $registry = $this->factory()->registry();

        $users = $registry->getTableSchema($registry->getEntity(User::class));

        $indexes = [];
        foreach ($users->getIndexes() as $index) {
            $indexes[] = $index->getColumns();
        }

        self::assertContains(['name'], $indexes);
    }

    public function testStiChildColumnsAreMergedIntoTheParentTable(): void
    {
        // TableInheritance must run BEFORE RenderTables (as in the official
        // docs): it merges the STI children's fields into the parent entity,
        // otherwise the children columns never reach the shared table.
        $registry = $this->factory([__DIR__ . '/../../Fixture/EntitySti'])->registry();

        $people = $registry->getTableSchema($registry->getEntity(StiPerson::class));
        $columns = array_map(static fn ($c): string => $c->getName(), $people->getColumns());

        self::assertContains('id', $columns);
        self::assertContains('name', $columns);
        self::assertContains('type', $columns);
        self::assertContains('position', $columns);
    }

    public function testJtiChildTableContainsOwnColumns(): void
    {
        $registry = $this->factory([__DIR__ . '/../../Fixture/EntityJti'])->registry();

        $invoices = $registry->getTableSchema($registry->getEntity(JtiInvoice::class));
        $columns = array_map(static fn ($c): string => $c->getName(), $invoices->getColumns());

        self::assertContains('id', $columns);
        self::assertContains('total', $columns);
    }

    public function testClassLevelForeignKeyAttributeIsRendered(): void
    {
        // The ForeignKeys generator renders standalone #[ForeignKey]
        // attributes (no relation involved).
        $registry = $this->factory([__DIR__ . '/../../Fixture/EntityFk'])->registry();

        $cities = $registry->getTableSchema($registry->getEntity(City::class));

        $foreignKeys = [];
        foreach ($cities->getForeignKeys() as $fk) {
            $foreignKeys[] = $fk->getColumns();
        }

        self::assertContains(['country_id'], $foreignKeys);
    }

    public function testMissingEntityDirectoriesThrow(): void
    {
        $factory = new AnnotatedSchemaFactory($this->dbal(), []);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('orm.entities');

        $factory->registry();
    }

    public function testCompiledSchemaSurvivesCacheRoundtrip(): void
    {
        $cacheFile = Sqlite::freshDirectory('annotated-cache-' . bin2hex(random_bytes(4))) . '/schema.php';

        $compiled = $this->factory()->build();
        new CachedSchemaFactory($this->factory(), $cacheFile)->dump($compiled);

        // A factory that only knows the cache file (no entity scanning) builds the same schema.
        $cached = new CachedSchemaFactory($this->factory([]), $cacheFile)->build();

        self::assertSame($compiled->getRoles(), $cached->getRoles());
        self::assertSame(
            $compiled->define('user', SchemaInterface::COLUMNS),
            $cached->define('user', SchemaInterface::COLUMNS)
        );
    }

    /**
     * @param list<string> $directories
     */
    private function factory(array $directories = [self::ENTITY_DIR]): AnnotatedSchemaFactory
    {
        return new AnnotatedSchemaFactory($this->dbal(), $directories);
    }

    private function dbal(): DatabaseProviderInterface
    {
        return new DatabaseManager(
            new DatabaseConfig([
                'default' => 'default',
                'databases' => ['default' => ['connection' => 'sqlite']],
                'connections' => ['sqlite' => Sqlite::memoryDriver()],
            ]),
            new PerContextConnectionSource(),
            new ArrayContextStore()
        );
    }

    private function fileDbal(string $name): DatabaseProviderInterface
    {
        return new DatabaseManager(
            new DatabaseConfig([
                'default' => 'default',
                'databases' => ['default' => ['connection' => 'sqlite']],
                'connections' => ['sqlite' => Sqlite::fileDriver($name)],
            ]),
            new PerContextConnectionSource(),
            new ArrayContextStore()
        );
    }
}
