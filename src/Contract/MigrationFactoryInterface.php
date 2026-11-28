<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Cycle\Migrations\Config\MigrationConfig;
use Cycle\Migrations\Migrator;
use RuntimeException;

/**
 * Gives access to the configured `cycle/migrations` stack.
 *
 * Implementations assemble the native Cycle objects from the plugin
 * configuration and manage the migrations tracking table themselves (the
 * native {@see Migrator} only does that for `Cycle\Database\DatabaseManager`).
 * Consumers depend on this contract only (DIP).
 *
 * @api
 */
interface MigrationFactoryInterface
{
    /**
     * Native Cycle migration configuration.
     */
    public function config(): MigrationConfig;

    /**
     * A migrator bound to the plugin's database manager.
     */
    public function migrator(): Migrator;

    /**
     * Creates the migrations directory (for generated migrations) when it
     * does not exist yet.
     *
     * @throws RuntimeException when the directory cannot be created
     */
    public function ensureDirectory(): void;

    /**
     * True when every configured database already has the migrations
     * tracking table with the expected structure.
     */
    public function isConfigured(): bool;

    /**
     * Creates the migrations tracking table in every configured database.
     */
    public function configure(): void;
}
