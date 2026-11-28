<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Migrations;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\Database\Schema\AbstractTable;
use Cycle\Database\Table;
use Cycle\Migrations\Config\MigrationConfig;
use Cycle\Migrations\FileRepository;
use Cycle\Migrations\Migrator;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\MigrationFactoryInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Assembles the native `cycle/migrations` stack (config + file repository +
 * migrator) from the `migrations` section of the plugin configuration.
 *
 * The migrations tracking table is managed here: the native
 * {@see Migrator::configure()} only knows `Cycle\Database\DatabaseManager`,
 * while this package ships its own coroutine-safe provider.
 *
 * Objects are created lazily and cached — the manager is immutable from the
 * outside; everything is built on top of the injected dependencies (DIP).
 */
final class MigrationManager implements MigrationFactoryInterface
{
    private ?MigrationConfig $config = null;

    private ?Migrator $migrator = null;

    /**
     * @param array<string, mixed> $options the `migrations` section of the cycle config:
     *        directory (required), table, namespace, safe, vendor_directories
     */
    public function __construct(
        private readonly DatabaseProviderInterface $dbal,
        private readonly DatabaseConfig $databaseConfig,
        private readonly array $options = [],
    ) {}

    /**
     * @throws InvalidArgumentException when the migrations directory is not configured
     */
    public function config(): MigrationConfig
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $directory = (string)($this->options['directory'] ?? '');

        if ($directory === '') {
            throw new InvalidArgumentException(
                'Migrations require a directory: set migrations.directory in the cycle config.'
            );
        }

        $this->config = new MigrationConfig([
            'directory' => $directory,
            'table' => (string)($this->options['table'] ?? 'cycle_orm_migrations'),
            'namespace' => (string)($this->options['namespace'] ?? 'Database\Migrations'),
            'safe' => (bool)($this->options['safe'] ?? false),
            'vendorDirectories' => array_values((array)($this->options['vendor_directories'] ?? [])),
        ]);

        return $this->config;
    }

    public function migrator(): Migrator
    {
        if ($this->migrator === null) {
            $this->migrator = new Migrator(
                $this->config(),
                $this->dbal,
                new FileRepository($this->config()),
            );
        }

        return $this->migrator;
    }

    public function isConfigured(): bool
    {
        $tableName = $this->config()->getTable();
        \assert($tableName !== '');

        foreach (array_keys($this->databaseConfig->getDatabases()) as $database) {
            $db = $this->dbal->database((string)$database);
            $table = $db->table($tableName);
            \assert($table instanceof Table);

            if (!$table->exists()) {
                return false;
            }
        }

        return true;
    }

    public function configure(): void
    {
        $tableName = $this->config()->getTable();
        \assert($tableName !== '');

        foreach (array_keys($this->databaseConfig->getDatabases()) as $database) {
            $db = $this->dbal->database((string)$database);
            $table = $db->table($tableName);
            \assert($table instanceof Table);

            if ($table->exists()) {
                continue;
            }

            $schema = $table->getSchema();
            $this->declareMigrationTable($schema);
            $schema->save();
        }
    }

    /**
     * Creates the migrations directory if it does not exist yet.
     *
     * @throws RuntimeException when the directory cannot be created
     */
    public function ensureDirectory(): void
    {
        $directory = $this->config()->getDirectory();

        if (is_dir($directory)) {
            return;
        }

        if (!mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create the migrations directory: {$directory}");
        }
    }

    /**
     * The same structure the native `Migrator::declareMigrationTableSchema()`
     * declares (kept in sync with cycle/migrations 4.x).
     */
    private function declareMigrationTable(AbstractTable $schema): void
    {
        $schema->primary('id');
        $schema->string('migration', 191)->nullable(false);
        $schema->datetime('time_executed')->datetime(6);
        $schema->datetime('created_at')->datetime(6);
        $schema->index(['migration', 'created_at'])->unique();

        if ($schema->hasIndex(['migration'])) {
            $schema->dropIndex(['migration']);
        }
    }
}
