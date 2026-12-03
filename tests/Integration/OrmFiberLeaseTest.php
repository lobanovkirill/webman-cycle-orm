<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use Cycle\Schema\Generator\SyncTables;
use Fiber;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Orm\OrmFactory;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\WebmanContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use support\Context;

/**
 * Regression tests for the "temporary Spiral container fiber" bug.
 *
 * Cycle's ORM Factory resolves mappers/sources through a Spiral container.
 * Before the fix, every `Container::make()` inside a request fiber ran in a
 * temporary nested fiber (`ContainerScope::runScope`), so the database
 * connection lease acquired while a mapper resolved its source was registered
 * in that dying fiber's context. The moment the fiber was reclaimed, the
 * lease release rolled back the *running* transaction and (with the pooled
 * source) returned the connection to the pool while the ORM kept writing
 * through it — the first request of every worker failed with foreign-key
 * violations or silently lost writes.
 *
 * @internal
 */
#[CoversClass(OrmFactory::class)]
final class OrmFiberLeaseTest extends TestCase
{
    protected function tearDown(): void
    {
        Context::destroy();
    }

    /**
     * The original production failure: a cascade persist whose child mapper is
     * created in the middle of `EntityManager::run()` must commit atomically.
     */
    public function testCascadePersistInsideAFiberCommitsTheWholeTransaction(): void
    {
        $kernel = $this->kernel();
        $this->syncTables($kernel);

        $fiber = new Fiber(static function () use ($kernel): void {
            $author = new Author();
            $author->name = 'kirill';
            $author->addBook('webman-cycle-orm');

            $kernel->ormFactory()->entityManager()->persist($author)->run();
        });
        $fiber->start();

        // A fresh context must see both rows: the transaction was committed,
        // not rolled back by a lease release fired mid-run.
        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM authors')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM books')->fetchColumn());
    }

    /**
     * The lease behind the ORM's write path must live in the request fiber's
     * context, not in an internal short-lived fiber.
     */
    public function testMapperResolutionStaysInTheRequestFiber(): void
    {
        $kernel = $this->kernel();
        $this->syncTables($kernel);

        $fiber = new Fiber(static function () use ($kernel): bool {
            $requestDatabase = $kernel->databaseManager()->database();

            // First persist triggers the mapper (and its source) resolution.
            $author = new Author();
            $author->name = 'kirill';
            $kernel->ormFactory()->entityManager()->persist($author)->run();

            $orm = $kernel->ormFactory()->orm();
            $sourceDatabase = $orm->getSource('author')->getDatabase();

            return $sourceDatabase === $requestDatabase;
        });

        $fiber->start();

        self::assertTrue($fiber->getReturn());
    }

    /**
     * An open transaction on the ORM's write connection must survive
     * garbage-collection runs inside the same request.
     */
    public function testOpenTransactionSurvivesGarbageCollectionInsideAFiber(): void
    {
        $kernel = $this->kernel();
        $this->syncTables($kernel);

        $fiber = new Fiber(static function () use ($kernel): int {
            $author = new Author();
            $author->name = 'kirill';
            $kernel->ormFactory()->entityManager()->persist($author)->run();

            $driver = $kernel->ormFactory()->orm()->getSource('author')->getDatabase()->getDriver();

            $driver->beginTransaction();
            gc_collect_cycles();

            $level = $driver->getTransactionLevel();
            $driver->rollbackTransaction();

            return $level;
        });

        $fiber->start();

        self::assertSame(1, $fiber->getReturn());
    }

    private function kernel(): Kernel
    {
        return new KernelBuilder(new WebmanContextStore())->build(Sqlite::settings(
            new SQLiteDriverConfig(
                connection: new FileConnectionConfig(
                    Sqlite::freshDirectory('fiber-' . bin2hex(random_bytes(4))) . '/database.sqlite'
                ),
            ),
            [
                'connection_source' => 'pooled',
                'orm' => [
                    'mode' => 'annotated',
                    'entities' => [\dirname(__DIR__) . '/Fixture/EntityRelation'],
                ],
            ]
        ));
    }

    private function syncTables(Kernel $kernel): void
    {
        $registry = new RegistryResolver()->resolve($kernel->schemaFactory());

        self::assertNotNull($registry);

        new SyncTables()->run($registry);

        // SyncTables leased a connection in the *current* (non-fiber) context;
        // end it so every test phase starts from a clean context.
        Context::destroy();
    }
}
