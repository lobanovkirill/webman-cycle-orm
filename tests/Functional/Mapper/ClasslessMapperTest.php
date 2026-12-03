<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use Cycle\ORM\Mapper\ClasslessMapper;
use Cycle\ORM\Schema;
use stdClass;

/**
 * ClasslessMapper: proxy classes are generated on the fly for role-based
 * entities defined through the plugin's array schema mode.
 *
 * @internal
 */
final class ClasslessMapperTest extends ArraySchemaTestCase
{
    public function testMakePersistAndSelect(): void
    {
        $kernel = $this->kernel(
            [
                'user' => [
                    Schema::MAPPER => ClasslessMapper::class,
                    Schema::DATABASE => 'default',
                    Schema::TABLE => 'users',
                    Schema::PRIMARY_KEY => 'id',
                    Schema::COLUMNS => ['id' => 'id', 'name' => 'name'],
                    Schema::TYPECAST => ['id' => 'int'],
                    Schema::RELATIONS => [],
                ],
            ],
            'CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))',
        );

        $orm = $kernel->ormFactory()->orm();

        /** @var object{name: string, id: int} $user */
        $user = $orm->make('user', ['name' => 'classless']);
        self::assertNotInstanceOf(stdClass::class, $user);

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        /** @var object{name: string, id: int}|null $found */
        $found = $orm->getRepository('user')->findByPK(1);

        self::assertNotNull($found);
        self::assertNotInstanceOf(stdClass::class, $found);
        self::assertSame('classless', $found->name);
        self::assertSame(1, $found->id);
    }
}
