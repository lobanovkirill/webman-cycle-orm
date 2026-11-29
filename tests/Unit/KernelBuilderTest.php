<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit;

use InvalidArgumentException;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Migrations\MigrationManager;
use KLobanov\CycleOrm\Orm\OrmFactory;
use KLobanov\CycleOrm\Schema\ArraySchemaFactory;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Support\ArraySettings;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(KernelBuilder::class)]
final class KernelBuilderTest extends TestCase
{
    public function testBuildsKernelForEveryConnectionSource(): void
    {
        foreach (['per-context', 'pooled', 'process-shared'] as $source) {
            $kernel = $this->builder()->build($this->settings(source: $source));

            self::assertInstanceOf(Kernel::class, $kernel);
            self::assertSame($source, $kernel->settings()->get('connection_source'));
        }
    }

    public function testKernelExposesAssembledServices(): void
    {
        $kernel = $this->builder()->build($this->settings());

        self::assertSame('default', $kernel->config()->getDefaultDatabase());
        self::assertSame($kernel->databaseManager(), $kernel->databaseProvider());
        self::assertInstanceOf(OrmFactory::class, $kernel->ormFactory());
        self::assertInstanceOf(ArraySchemaFactory::class, $kernel->schemaFactory());
        self::assertInstanceOf(MigrationManager::class, $kernel->migrations());
    }

    public function testUnknownConnectionSourceThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Unknown connection_source');

        $this->builder()->build($this->settings(source: 'nope'));
    }

    public function testUnknownOrmModeThrows(): void
    {
        $settings = new ArraySettings([
            'connection_source' => 'per-context',
            'database' => $this->settings()->get('database'),
            'orm' => ['mode' => 'nope'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Unknown orm.mode');

        $this->builder()->build($settings);
    }

    public function testSchemaCacheSettingWrapsFactoryInCachedDecorator(): void
    {
        $settings = new ArraySettings([
            'connection_source' => 'per-context',
            'database' => $this->settings()->get('database'),
            'orm' => [
                'mode' => 'array',
                'schema' => [],
                'schema_cache' => '/nonexistent/cache/schema.php',
            ],
        ]);

        $kernel = $this->builder()->build($settings);

        self::assertInstanceOf(CachedSchemaFactory::class, $kernel->schemaFactory());
    }

    private function builder(): KernelBuilder
    {
        return new KernelBuilder(new ArrayContextStore());
    }

    private function settings(string $source = 'per-context'): ArraySettings
    {
        return Sqlite::settings(Sqlite::memoryDriver(), [
            'connection_source' => $source,
            'orm' => ['mode' => 'array', 'schema' => []],
            'migrations' => ['directory' => sys_get_temp_dir() . '/webman-cycle-orm-tests/migrations'],
        ]);
    }
}
