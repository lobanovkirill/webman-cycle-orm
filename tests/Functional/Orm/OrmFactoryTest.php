<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Orm;

use Cycle\Schema\Generator\SyncTables;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Orm\OrmFactory;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Entity\User;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(OrmFactory::class)]
final class OrmFactoryTest extends TestCase
{
    public function testPersistAndFindRoundtrip(): void
    {
        $kernel = $this->kernel(store: new ArrayContextStore());

        $this->syncTables($kernel);

        $user = new User();
        $user->name = 'kirill';

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        self::assertGreaterThan(0, $user->id);

        $found = $kernel->ormFactory()->orm()->getRepository(User::class)->findByPK($user->id);

        self::assertInstanceOf(User::class, $found);
        self::assertSame('kirill', $found->name);
    }

    public function testEveryContextGetsItsOwnOrmInstanceWithFreshHeap(): void
    {
        // Both kernels share the same SQLite file (only the ORM context differs).
        $driver = Sqlite::fileDriver('orm-' . bin2hex(random_bytes(4)));
        $kernelA = $this->kernel($driver, new ArrayContextStore());
        $kernelB = $this->kernel($driver, new ArrayContextStore());

        $this->syncTables($kernelA);

        $user = new User();
        $user->name = 'kirill';
        $kernelA->ormFactory()->entityManager()->persist($user)->run();

        $ormA = $kernelA->ormFactory()->orm();
        $ormB = $kernelB->ormFactory()->orm();

        // ORM instances are context-scoped, so identity maps never leak between "requests".
        self::assertNotSame($ormA, $ormB);

        // Both instances can read what the other one wrote.
        $found = $ormB->getRepository(User::class)->findByPK($user->id);

        self::assertInstanceOf(User::class, $found);
        self::assertSame('kirill', $found->name);
    }

    public function testEntityManagerIsAlwaysFresh(): void
    {
        $kernel = $this->kernel(store: new ArrayContextStore());

        self::assertNotSame(
            $kernel->ormFactory()->entityManager(),
            $kernel->ormFactory()->entityManager()
        );
    }

    public function testSchemaIsCompiledLazily(): void
    {
        $kernel = $this->kernel(store: new ArrayContextStore());

        $schema = $kernel->ormFactory()->schema();

        self::assertContains('user', $schema->getRoles());
        self::assertSame($schema, $kernel->ormFactory()->schema());
    }

    private function syncTables(Kernel $kernel): void
    {
        $registry = new RegistryResolver()->resolve($kernel->schemaFactory());

        self::assertNotNull($registry);

        new SyncTables()->run($registry);
    }

    private function kernel(?SQLiteDriverConfig $driver = null, ?ArrayContextStore $store = null): Kernel
    {
        return new KernelBuilder($store ?? new ArrayContextStore())->build(Sqlite::settings(
            $driver ?? Sqlite::fileDriver('orm-' . bin2hex(random_bytes(4))),
            [
                'orm' => [
                    'mode' => 'annotated',
                    'entities' => [\dirname(__DIR__, 2) . '/Fixture/Entity'],
                ],
            ]
        ));
    }
}
