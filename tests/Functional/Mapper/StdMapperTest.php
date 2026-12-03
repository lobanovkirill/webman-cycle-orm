<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use Cycle\ORM\EntityManager;
use Cycle\ORM\Mapper\StdMapper;
use Cycle\ORM\Relation;
use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Select;
use stdClass;

/**
 * StdMapper: entities carried by plain \stdClass objects, defined through
 * the plugin's array schema mode (the "Manual Schema Definition" example of
 * the Cycle ORM dynamic schema docs).
 *
 * @internal
 */
final class StdMapperTest extends ArraySchemaTestCase
{
    private const string USERS_DDL = 'CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR(255))';
    private const string COMMENTS_DDL = 'CREATE TABLE comments (id INTEGER PRIMARY KEY, user_id INTEGER, message VARCHAR(255))';

    public function testMakePersistAndSelect(): void
    {
        $kernel = $this->kernel(self::schema(), self::USERS_DDL);

        $orm = $kernel->ormFactory()->orm();
        $user = $orm->make('user', ['name' => 'std']);

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        $found = $orm->getRepository('user')->findByPK(1);

        self::assertInstanceOf(stdClass::class, $found);
        self::assertSame('std', $found->name);
        // TYPECAST => ['id' => 'int'] applies to role-based entities too.
        self::assertSame(1, $found->id);
    }

    public function testHasManyRelationThroughArraySchema(): void
    {
        $kernel = $this->kernel(self::schema(), self::USERS_DDL, self::COMMENTS_DDL);

        $orm = $kernel->ormFactory()->orm();

        $user = $orm->make('user', ['name' => 'std']);
        self::assertInstanceOf(stdClass::class, $user);
        $user->comments = [$orm->make('comment', ['message' => 'first'])];

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        $database = $kernel->databaseManager()->database();
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM users')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM comments')->fetchColumn());

        $found = new Select($orm, 'user');
        $found = $found->load('comments')->wherePK(1)->fetchOne();

        self::assertInstanceOf(stdClass::class, $found);
        self::assertIsArray($found->comments);
        self::assertCount(1, $found->comments);
        self::assertSame('first', $found->comments[0]->message);
    }

    /**
     * The "change the ORM schema at runtime" path of the dynamic schema
     * docs: `$orm->with(schema:)` derives an ORM with an extra role from the
     * plugin-managed one.
     */
    public function testRuntimeSchemaOverride(): void
    {
        $kernel = $this->kernel(
            self::schema(),
            self::USERS_DDL,
            'CREATE TABLE tags (id INTEGER PRIMARY KEY, label VARCHAR(255))',
        );

        $schema = self::schema();
        $schema['tag'] = [
            SchemaInterface::MAPPER => StdMapper::class,
            SchemaInterface::DATABASE => 'default',
            SchemaInterface::TABLE => 'tags',
            SchemaInterface::PRIMARY_KEY => 'id',
            SchemaInterface::COLUMNS => ['id' => 'id', 'label' => 'label'],
            SchemaInterface::TYPECAST => ['id' => 'int'],
            SchemaInterface::RELATIONS => [],
        ];

        $orm = $kernel->ormFactory()->orm()->with(schema: new Schema($schema));

        $tag = $orm->make('tag', ['label' => 'runtime']);
        new EntityManager($orm)->persist($tag)->run();

        $found = $orm->getRepository('tag')->findByPK(1);

        self::assertInstanceOf(stdClass::class, $found);
        self::assertSame('runtime', $found->label);
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        return [
            'user' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'users',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id' => 'id', 'name' => 'name'],
                Schema::TYPECAST => ['id' => 'int'],
                Schema::RELATIONS => [
                    'comments' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => 'comment',
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                ],
            ],
            'comment' => [
                Schema::MAPPER => StdMapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comments',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id' => 'id', 'user_id' => 'user_id', 'message' => 'message'],
                Schema::TYPECAST => ['id' => 'int'],
                Schema::RELATIONS => [],
            ],
        ];
    }
}
