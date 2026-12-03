<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Schema;

use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use stdClass;

/**
 * @internal
 */
#[CoversClass(CachedSchemaFactory::class)]
final class CachedSchemaFactoryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = Sqlite::freshDirectory('schema-cache-' . bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        Sqlite::removeDirectory(\dirname($this->directory));
    }

    public function testDumpWritesExecutableCacheFile(): void
    {
        $cacheFile = $this->directory . '/nested/schema.php';
        $factory = new CachedSchemaFactory(new CountingSchemaFactory(), $cacheFile);

        $factory->dump($this->schema());

        self::assertFileExists($cacheFile);

        $loaded = include $cacheFile;

        self::assertIsArray($loaded);
        self::assertSame(['user'], array_keys($loaded));
        self::assertSame('users', $loaded['user'][SchemaInterface::TABLE]);
    }

    public function testBuildReadsCacheWithoutTouchingInnerFactory(): void
    {
        $cacheFile = $this->directory . '/schema.php';
        $inner = new CountingSchemaFactory();
        $factory = new CachedSchemaFactory($inner, $cacheFile);

        // First call compiles through the inner factory and dumps the cache.
        $factory->build();
        $compiled = $inner->calls;
        self::assertGreaterThanOrEqual(1, $compiled);

        // Second call is served from the cache file — no recompilation.
        $schema = $factory->build();

        self::assertSame($compiled, $inner->calls);
        self::assertSame('users', $schema->define('user', SchemaInterface::TABLE));
    }

    public function testInvalidCacheFallsBackToInnerFactoryWhenNotStrict(): void
    {
        $cacheFile = $this->directory . '/schema.php';
        file_put_contents($cacheFile, '<?php return "not-an-array";');

        $factory = new CachedSchemaFactory(new CountingSchemaFactory(), $cacheFile);
        $schema = $factory->build();

        self::assertSame('users', $schema->define('user', SchemaInterface::TABLE));
    }

    public function testInvalidCacheThrowsWhenStrict(): void
    {
        $cacheFile = $this->directory . '/schema.php';
        file_put_contents($cacheFile, '<?php throw new RuntimeException("broken");');

        $factory = new CachedSchemaFactory(new CountingSchemaFactory(), $cacheFile, strict: true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid schema cache');

        $factory->build();
    }

    public function testDumpPreservesEverySchemaInterfaceKey(): void
    {
        // Enumerate the interface constants via reflection as well: the
        // invariant under test is "dump() covers every SchemaInterface key",
        // so a constant added by a cycle/orm update joins the test for free.
        /** @var array<string, int> $constants */
        $constants = new ReflectionClass(SchemaInterface::class)->getConstants();
        $constants = array_filter($constants, is_int(...));

        $role = [];
        foreach ($constants as $name => $key) {
            // The Schema constructor strips ROLE (the role name is the array
            // key, define($role, ROLE) is always null) and normalizes
            // RELATIONS/CHILDREN, so those must be arrays; every other key
            // round-trips as an opaque marker.
            if ($key === SchemaInterface::ROLE) {
                continue;
            }

            $role[$key] = \in_array($key, [SchemaInterface::RELATIONS, SchemaInterface::CHILDREN], true)
                ? []
                : 'marker-' . $name;
        }

        $cacheFile = $this->directory . '/schema.php';
        $factory = new CachedSchemaFactory(new CountingSchemaFactory(), $cacheFile);

        $factory->dump(new Schema(['user' => $role]));

        $loaded = include $cacheFile;

        self::assertIsArray($loaded);
        foreach ($constants as $name => $key) {
            if ($key === SchemaInterface::ROLE) {
                continue;
            }

            self::assertArrayHasKey($key, $loaded['user'], $name);
            self::assertSame($role[$key], $loaded['user'][$key], $name);
        }
    }

    private function schema(): SchemaInterface
    {
        return new Schema([
            'user' => [
                SchemaInterface::ENTITY => stdClass::class,
                SchemaInterface::MAPPER => stdClass::class,
                SchemaInterface::DATABASE => 'default',
                SchemaInterface::TABLE => 'users',
                SchemaInterface::PRIMARY_KEY => 'id',
                SchemaInterface::COLUMNS => ['id' => 'id'],
            ],
        ]);
    }
}

/**
 * Schema factory stub counting how many times the schema was compiled.
 */
final class CountingSchemaFactory implements SchemaFactoryInterface
{
    public int $calls = 0;

    public function build(): SchemaInterface
    {
        ++$this->calls;

        return new Schema([
            'user' => [
                SchemaInterface::ENTITY => stdClass::class,
                SchemaInterface::MAPPER => stdClass::class,
                SchemaInterface::DATABASE => 'default',
                SchemaInterface::TABLE => 'users',
                SchemaInterface::PRIMARY_KEY => 'id',
                SchemaInterface::COLUMNS => ['id' => 'id'],
            ],
        ]);
    }
}
