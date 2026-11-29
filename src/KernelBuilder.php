<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm;

use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionSourceInterface;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use KLobanov\CycleOrm\Contract\SettingsInterface;
use KLobanov\CycleOrm\Database\DatabaseManager;
use KLobanov\CycleOrm\Database\PerContextConnectionSource;
use KLobanov\CycleOrm\Database\PooledConnectionSource;
use KLobanov\CycleOrm\Database\ProcessSharedConnectionSource;
use KLobanov\CycleOrm\Migrations\MigrationManager;
use KLobanov\CycleOrm\Orm\OrmFactory;
use KLobanov\CycleOrm\Schema\AnnotatedSchemaFactory;
use KLobanov\CycleOrm\Schema\ArraySchemaFactory;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Support\LevelFilterLogger;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

/**
 * Assembles the whole kernel (config → connection source → database manager →
 * schema → ORM factory) from settings. The only place that knows how the
 * pieces fit together — everything else depends on contracts (DIP).
 */
final class KernelBuilder
{
    public const string SOURCE_PER_CONTEXT = 'per-context';

    public const string SOURCE_POOLED = 'pooled';

    public const string SOURCE_PROCESS_SHARED = 'process-shared';

    public function __construct(
        private readonly ContextStoreInterface $store,
        private readonly ?ContainerInterface $container = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * @throws InvalidArgumentException on invalid settings
     */
    public function build(SettingsInterface $settings): Kernel
    {
        $config = new DatabaseConfig((array)$settings->get('database', []));
        $logger = $this->resolveLogger($settings);

        $databaseManager = new DatabaseManager(
            $config,
            $this->buildConnectionSource($settings, $config, $logger),
            $this->store,
        );

        $schemaFactory = $this->buildSchemaFactory($settings, $databaseManager);

        $orm = new OrmFactory(
            $databaseManager,
            $schemaFactory,
            $this->store,
            $this->defaultSchemaClasses($settings),
            // Behaviors are enabled only when the setting is on AND a container
            // is available; the EventDrivenCommandGenerator is then constructed
            // lazily together with the ORM.
            (bool)$settings->get('orm.behaviors', true) ? $this->container : null,
        );

        $migrations = new MigrationManager(
            $databaseManager,
            $config,
            (array)$settings->get('migrations', []),
        );

        return new Kernel($config, $databaseManager, $orm, $schemaFactory, $migrations, $settings, $this->store);
    }

    private function buildConnectionSource(
        SettingsInterface $settings,
        DatabaseConfig $config,
        ?LoggerInterface $logger,
    ): ConnectionSourceInterface {
        $mode = (string)$settings->get('connection_source', self::SOURCE_PER_CONTEXT);

        return match ($mode) {
            self::SOURCE_POOLED => new PooledConnectionSource(
                $config,
                (array)$settings->get('pool', []),
                $logger,
            ),
            self::SOURCE_PROCESS_SHARED => new ProcessSharedConnectionSource($logger),
            self::SOURCE_PER_CONTEXT, '' => new PerContextConnectionSource($logger),
            default => throw new InvalidArgumentException(
                "Unknown connection_source `{$mode}` (expected: per-context, pooled, process-shared)"
            ),
        };
    }

    private function buildSchemaFactory(SettingsInterface $settings, DatabaseManager $databaseManager): SchemaFactoryInterface
    {
        $mode = (string)$settings->get('orm.mode', 'annotated');

        $factory = match ($mode) {
            'array' => new ArraySchemaFactory((array)$settings->get('orm.schema', [])),
            'annotated' => new AnnotatedSchemaFactory(
                $databaseManager,
                $this->stringList($settings->get('orm.entities', [])),
                $this->stringList($settings->get('orm.exclude_entities', [])),
                withBehaviors: (bool)$settings->get('orm.behaviors', true),
            ),
            default => throw new InvalidArgumentException(
                "Unknown orm.mode `{$mode}` (expected: annotated, array)"
            ),
        };

        $cache = $settings->get('orm.schema_cache');

        if (\is_string($cache) && $cache !== '') {
            $factory = new CachedSchemaFactory($factory, $cache);
        }

        return $factory;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        return array_values(array_map(
            static fn (mixed $item): string => (string)$item,
            \is_array($value) ? $value : []
        ));
    }

    /**
     * @return array<class-string, class-string>|null
     */
    private function defaultSchemaClasses(SettingsInterface $settings): ?array
    {
        $classes = (array)$settings->get('orm.default_schema_classes', []);

        return $classes === [] ? null : $classes;
    }

    private function resolveLogger(SettingsInterface $settings): LoggerInterface
    {
        if (!$settings->get('logger.enabled', false) || $this->logger === null) {
            return new NullLogger();
        }

        return new LevelFilterLogger(
            $this->logger,
            (string)$settings->get('logger.level', LogLevel::DEBUG),
        );
    }
}
