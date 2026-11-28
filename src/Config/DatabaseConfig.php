<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Config;

use Cycle\Database\Config\DatabasePartial;
use Cycle\Database\Config\DriverConfig;
use Cycle\Database\Config\PDOConnectionConfig;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Exception\ConfigException;
use Cycle\Database\NamedInterface;
use InvalidArgumentException;

/**
 * Database/connection configuration, 100% compatible with the native
 * Cycle ORM configuration format (`databases`, `connections`, `aliases`, `default`).
 *
 * Unlike the Spiral framework variant it does not depend on `spiral/core`;
 * it is a plain, immutable, framework-free value object (ISP + DIP).
 *
 * @api
 */
final class DatabaseConfig
{
    public const string DEFAULT_DATABASE = 'default';

    /**
     * @var array{
     *     default?: string,
     *     aliases?: array<string, string>,
     *     databases?: array<string, array<string, mixed>>,
     *     connections?: array<string, mixed>,
     *     drivers?: array<string, mixed>
     * }
     */
    private readonly array $config;

    /**
     * @param array{
     *     default?: string,
     *     aliases?: array<string, string>,
     *     databases?: array<string, array<string, mixed>>,
     *     connections?: array<string, mixed>,
     *     drivers?: array<string, mixed>
     * } $config
     */
    public function __construct(array $config)
    {
        $this->config = array_merge([
            'default' => self::DEFAULT_DATABASE,
            'aliases' => [],
            'databases' => [],
            'connections' => [],
            'drivers' => [],
        ], $config);
    }

    public function getDefaultDatabase(): string
    {
        $name = (string)$this->config['default'];

        return $this->resolveAlias($name);
    }

    /**
     * @return array<string, DatabasePartial>
     */
    public function getDatabases(): array
    {
        $result = [];
        foreach (array_keys($this->config['databases']) as $database) {
            $result[$database] = $this->getDatabase((string)$database);
        }

        return $result;
    }

    /**
     * @return array<string, DriverInterface>
     */
    public function getDrivers(): array
    {
        $result = [];
        foreach (array_keys($this->getDriverConfigs()) as $driver) {
            $result[$driver] = $this->getDriver((string)$driver);
        }

        return $result;
    }

    /**
     * Raw connection definitions; entries must be DriverConfig instances.
     *
     * @return array<string, mixed>
     */
    public function getDriverConfigs(): array
    {
        return array_merge($this->config['drivers'], $this->config['connections']);
    }

    /**
     * @return array<string, string>
     */
    public function getAliases(): array
    {
        return $this->config['aliases'];
    }

    public function hasDatabase(string $database): bool
    {
        return isset($this->config['databases'][$this->resolveAlias($database)]);
    }

    /**
     * @throws ConfigException when the database is not defined
     */
    public function getDatabase(string $database): DatabasePartial
    {
        $database = $this->resolveAlias($database);
        \assert($database !== '');

        if (!$this->hasDatabase($database)) {
            throw new ConfigException("Undefined database `{$database}`");
        }

        $config = $this->config['databases'][$database];

        return new DatabasePartial(
            $database,
            $config['tablePrefix'] ?? $config['prefix'] ?? '',
            $config['connection'] ?? $config['write'] ?? $config['driver'],
            $config['readConnection'] ?? $config['read'] ?? $config['readDriver'] ?? null
        );
    }

    public function hasDriver(string $driver): bool
    {
        $driver = $this->resolveAlias($driver);

        return isset($this->config['connections'][$driver]) || isset($this->config['drivers'][$driver]);
    }

    /**
     * Instantiate the driver described by the given named connection.
     *
     * @throws ConfigException when the driver is not defined
     * @throws InvalidArgumentException when the configured connection is not a DriverConfig
     */
    public function getDriver(string $driver): DriverInterface
    {
        $driver = $this->resolveAlias($driver);
        \assert($driver !== '');

        if (!$this->hasDriver($driver)) {
            throw new ConfigException("Undefined driver `{$driver}`");
        }

        $config = $this->getDriverConfigs()[$driver];

        if (!$config instanceof DriverConfig) {
            throw new InvalidArgumentException(
                vsprintf('Driver config must be an instance of %s, but %s passed', [
                    DriverConfig::class,
                    get_debug_type($config),
                ])
            );
        }

        $driverObject = $config->driver::create($config);

        if ($driverObject instanceof NamedInterface) {
            return $driverObject->withName($driver);
        }

        return $driverObject;
    }

    /**
     * Returns the raw DriverConfig bound to the driver used by a named database.
     *
     * @return DriverConfig<PDOConnectionConfig>
     * @throws ConfigException when the database or its driver is not defined
     */
    public function getDriverConfig(string $database): DriverConfig
    {
        $driver = $this->getDatabase($database)->getDriver();

        if (!$this->hasDriver($driver)) {
            throw new ConfigException("Undefined driver `{$driver}`");
        }

        $config = $this->getDriverConfigs()[$driver];

        if (!$config instanceof DriverConfig) {
            throw new InvalidArgumentException(
                vsprintf('Driver config must be an instance of %s, but %s passed', [
                    DriverConfig::class,
                    get_debug_type($config),
                ])
            );
        }

        return $config;
    }

    private function resolveAlias(string $name): string
    {
        return $this->config['aliases'][$name] ?? $name;
    }
}
