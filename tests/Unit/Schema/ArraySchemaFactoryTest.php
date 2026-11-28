<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Schema;

use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use KLobanov\CycleOrm\Schema\ArraySchemaFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @internal
 */
#[CoversClass(ArraySchemaFactory::class)]
final class ArraySchemaFactoryTest extends TestCase
{
    public function testBuildReturnsSchemaFromArray(): void
    {
        $factory = new ArraySchemaFactory([
            'user' => [
                SchemaInterface::ENTITY => stdClass::class,
                SchemaInterface::MAPPER => stdClass::class,
                SchemaInterface::DATABASE => 'default',
                SchemaInterface::TABLE => 'users',
                SchemaInterface::PRIMARY_KEY => 'id',
                SchemaInterface::COLUMNS => ['id' => 'id'],
            ],
        ]);

        $schema = $factory->build();

        self::assertInstanceOf(Schema::class, $schema);
        self::assertSame(['user'], $schema->getRoles());
        self::assertSame('users', $schema->define('user', SchemaInterface::TABLE));
    }
}
