<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm;

use Cycle\Database\DatabaseProviderInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;
use KLobanov\CycleOrm\Contract\MigrationFactoryInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use KLobanov\CycleOrm\Contract\SettingsInterface;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Orm\OrmFactory;

/**
 * Immutable handle to the fully assembled integration services.
 *
 * Registered in the application container as a singleton; console commands
 * and the static {@see Cycle} locator resolve it from there.
 */
final readonly class Kernel
{
    public function __construct(
        private DatabaseConfig $config,
        private DatabaseManager $databaseManager,
        private OrmFactory $ormFactory,
        private SchemaFactoryInterface $schemaFactory,
        private MigrationFactoryInterface $migrations,
        private SettingsInterface $settings,
        private ContextStoreInterface $contextStore,
    ) {}

    public function config(): DatabaseConfig
    {
        return $this->config;
    }

    public function databaseManager(): DatabaseManager
    {
        return $this->databaseManager;
    }

    public function databaseProvider(): DatabaseProviderInterface
    {
        return $this->databaseManager;
    }

    public function ormFactory(): OrmFactory
    {
        return $this->ormFactory;
    }

    public function schemaFactory(): SchemaFactoryInterface
    {
        return $this->schemaFactory;
    }

    /**
     * Access to the `cycle/migrations` stack (config + migrator).
     */
    public function migrations(): MigrationFactoryInterface
    {
        return $this->migrations;
    }

    /**
     * The settings the kernel was built from (orm.*, make.*, migrations.*, …).
     */
    public function settings(): SettingsInterface
    {
        return $this->settings;
    }

    /**
     * The request/coroutine context store. Exposed so that non-HTTP code
     * (timers, custom Workerman processes) can end the context deterministically
     * via {@see ContextStoreInterface::destroy()}.
     */
    public function contextStore(): ContextStoreInterface
    {
        return $this->contextStore;
    }
}
