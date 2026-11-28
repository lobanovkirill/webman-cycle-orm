<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Database\Config\SQLite\MemoryConnectionConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Support\ArraySettings;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Shared SQLite fixtures for functional tests (ext-pdo_sqlite required).
 */
final class Sqlite
{
    /**
     * In-memory SQLite driver config.
     */
    public static function memoryDriver(): SQLiteDriverConfig
    {
        return new SQLiteDriverConfig(connection: new MemoryConnectionConfig());
    }

    /**
     * File-backed SQLite driver config; the file lives in a unique temp directory.
     */
    public static function fileDriver(string $name = 'test'): SQLiteDriverConfig
    {
        $directory = sys_get_temp_dir() . '/webman-cycle-orm-tests/' . $name;

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        return new SQLiteDriverConfig(connection: new FileConnectionConfig($directory . '/database.sqlite'));
    }

    /**
     * Minimal plugin settings with a single default SQLite database.
     *
     * @param array<string, mixed> $overrides merged over the defaults (dot keys are NOT
     *        supported here — merge top-level sections yourself when needed)
     */
    public static function settings(SQLiteDriverConfig $driver, array $overrides = []): ArraySettings
    {
        return new ArraySettings(array_merge([
            'connection_source' => 'per-context',
            'database' => [
                'default' => 'default',
                'databases' => ['default' => ['connection' => 'sqlite']],
                'connections' => ['sqlite' => $driver],
            ],
            'orm' => ['mode' => 'array', 'schema' => []],
            'migrations' => [
                'directory' => sys_get_temp_dir() . '/webman-cycle-orm-tests/migrations',
                'table' => 'cycle_orm_migrations',
                'namespace' => 'TestMigrations',
                'safe' => true,
            ],
        ], $overrides));
    }

    /**
     * Recreates a unique empty directory (for migration files / schema caches).
     */
    public static function freshDirectory(string $name): string
    {
        $directory = sys_get_temp_dir() . '/webman-cycle-orm-tests/' . $name;

        if (is_dir($directory)) {
            self::removeDirectory($directory);
        }

        mkdir($directory, 0o775, true);

        return $directory;
    }

    public static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
