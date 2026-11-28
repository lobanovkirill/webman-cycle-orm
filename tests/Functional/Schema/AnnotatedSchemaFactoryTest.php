<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Schema;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\ORM\SchemaInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\Schema\AnnotatedSchemaFactory;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Entity\Post;
use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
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
}
