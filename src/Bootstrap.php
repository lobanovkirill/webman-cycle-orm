<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm;

use Cycle\Database\DatabaseProviderInterface;
use KLobanov\CycleOrm\Contract\SettingsInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use support\Container;
use support\Log;
use Throwable;
use Webman\Bootstrap as BaseBootstrap;
use Webman\Exception\NotFoundException;
use Workerman\Worker;

/**
 * Initializes the Cycle ORM services when a webman worker starts.
 */
final readonly class Bootstrap implements BaseBootstrap
{
    public const string PLUGIN_NAME = 'klobanov.cycle-orm';

    /**
     * @throws NotFoundException
     */
    public static function start(?Worker $worker): void
    {
        $container = Container::instance();
        $settings = new Support\WebmanSettings();

        $kernel = new KernelBuilder(
            store: new Support\WebmanContextStore(),
            container: $container,
            logger: self::logger($settings),
        )->build($settings);

        $migrationManager = $kernel->migrations();
        \assert($migrationManager instanceof Migrations\MigrationManager);

        $definitions = [
            Kernel::class => static fn (): Kernel => $kernel,
            Database\DatabaseManager::class => static fn (): Database\DatabaseManager => $kernel->databaseManager(),
            DatabaseProviderInterface::class => static fn (): DatabaseProviderInterface => $kernel->databaseManager(),
            Contract\OrmFactoryInterface::class => static fn (): Contract\OrmFactoryInterface => $kernel->ormFactory(),
            Orm\OrmFactory::class => static fn (): Orm\OrmFactory => $kernel->ormFactory(),

            Contract\MigrationFactoryInterface::class => static fn (): Contract\MigrationFactoryInterface => $migrationManager,
            Migrations\MigrationManager::class => static fn (): Migrations\MigrationManager => $migrationManager,
        ];

        // If using standard DI container Webman\Container
        \assert(\is_object($container));

        if (method_exists($container, 'addDefinitions')) {
            $container->addDefinitions($definitions);
        } else {
            // If using PHP-DI (DI\Container)
            foreach ($definitions as $key => $definition) {
                \assert(method_exists($container, 'set'));
                $container->set($key, $definition);
            }
        }
    }

    /**
     * webman's `support\Log` is a static facade; `Log::channel('default')`
     * returns the PSR-3 monolog channel.
     */
    private static function logger(SettingsInterface $settings): LoggerInterface
    {
        try {
            if (class_exists(Log::class)) {
                $logger = Log::channel($settings->get('logger.channel'));

                return $logger instanceof LoggerInterface ? $logger : new NullLogger();
            }
        } catch (Throwable) {
            // Logging is optional — never block boot because of it.
        }

        return new NullLogger();
    }
}
