<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Config;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Config\SQLite\MemoryConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig as CycleSQLiteDriverConfig;
use Cycle\Database\Exception\ConfigException;
use Cycle\Database\NamedInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(DatabaseConfig::class)]
final class DatabaseConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new DatabaseConfig([]);

        self::assertSame('default', $config->getDefaultDatabase());
        self::assertSame([], $config->getAliases());
        self::assertSame([], $config->getDatabases());
        self::assertSame([], $config->getDriverConfigs());
    }

    public function testGetDatabaseReturnsPartial(): void
    {
        $config = new DatabaseConfig([
            'databases' => [
                'default' => ['connection' => 'sqlite', 'tablePrefix' => 'pre_'],
            ],
            'connections' => [
                'sqlite' => new SQLiteDriverConfig(connection: new MemoryConnectionConfig()),
            ],
        ]);

        $partial = $config->getDatabase('default');

        self::assertSame('default', $partial->getName());
        self::assertSame('pre_', $partial->getPrefix());
        self::assertSame('sqlite', $partial->getDriver());
        self::assertNull($partial->getReadDriver());
    }

    public function testAliasesAreResolved(): void
    {
        $config = new DatabaseConfig([
            'default' => 'main',
            'aliases' => ['main' => 'default'],
            'databases' => [
                'default' => ['connection' => 'sqlite'],
            ],
            'connections' => [
                'sqlite' => new SQLiteDriverConfig(connection: new MemoryConnectionConfig()),
            ],
        ]);

        self::assertSame('default', $config->getDefaultDatabase());
        self::assertTrue($config->hasDatabase('main'));
        self::assertSame('default', $config->getDatabase('main')->getName());
    }

    public function testUndefinedDatabaseThrows(): void
    {
        $config = new DatabaseConfig([]);

        $this->expectException(ConfigException::class);
        $config->getDatabase('missing');
    }

    public function testUndefinedDriverThrows(): void
    {
        $config = new DatabaseConfig([
            'databases' => ['default' => ['connection' => 'missing']],
        ]);

        $this->expectException(ConfigException::class);
        $config->getDriver('missing');
    }

    public function testNonDriverConfigConnectionThrows(): void
    {
        $config = new DatabaseConfig([
            'connections' => ['sqlite' => ['not-a-driver-config']],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $config->getDriver('sqlite');
    }

    public function testGetDriverCreatesNamedDriver(): void
    {
        $config = new DatabaseConfig([
            'connections' => [
                'sqlite' => new SQLiteDriverConfig(connection: new MemoryConnectionConfig()),
            ],
        ]);

        $driver = $config->getDriver('sqlite');

        self::assertInstanceOf(NamedInterface::class, $driver);
        self::assertSame('sqlite', $driver->getName());
    }

    public function testGetDriverConfig(): void
    {
        $driverConfig = new SQLiteDriverConfig(connection: new FileConnectionConfig(':memory:'));
        $config = new DatabaseConfig([
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => $driverConfig],
        ]);

        self::assertSame($driverConfig, $config->getDriverConfig('default'));
    }

    public function testLegacyDriversKeyIsMergedWithConnections(): void
    {
        $legacy = new SQLiteDriverConfig(connection: new MemoryConnectionConfig());
        $config = new DatabaseConfig([
            'drivers' => ['legacy' => $legacy],
        ]);

        self::assertSame(['legacy' => $legacy], $config->getDriverConfigs());
        self::assertInstanceOf(CycleSQLiteDriverConfig::class, $config->getDriverConfigs()['legacy']);
    }
}
