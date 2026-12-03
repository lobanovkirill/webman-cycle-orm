<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use Cycle\Schema\Generator\SyncTables;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Base class for the Cycle ORM feature-matrix tests: builds a real kernel
 * over a SQLite fixture with the annotated schema of the given fixture
 * directory and syncs the declared tables.
 */
abstract class FeatureTestCase extends TestCase
{
    /**
     * @param non-empty-string $fixtureDirectory entity directory under tests/Fixture
     */
    protected function kernel(
        string $fixtureDirectory,
        ?ContainerInterface $container = null,
        ?string $driverName = null,
        ?ArrayContextStore $store = null,
    ): Kernel {
        $kernel = new KernelBuilder($store ?? new ArrayContextStore(), $container)->build(Sqlite::settings(
            Sqlite::fileDriver($driverName ?? 'feature-' . bin2hex(random_bytes(4))),
            [
                'orm' => [
                    'mode' => 'annotated',
                    'entities' => [\dirname(__DIR__, 2) . '/Fixture/' . $fixtureDirectory],
                ],
            ]
        ));

        $registry = new RegistryResolver()->resolve($kernel->schemaFactory());
        self::assertNotNull($registry);
        new SyncTables()->run($registry);

        return $kernel;
    }
}
