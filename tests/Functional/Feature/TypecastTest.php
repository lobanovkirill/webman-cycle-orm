<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use DateTimeImmutable;
use KLobanov\CycleOrm\Tests\Fixture\EntityTypecast\Status;
use KLobanov\CycleOrm\Tests\Fixture\EntityTypecast\TypedRecord;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: typecasting — automatic scalar/datetime rules generated
 * by GenerateTypecast plus an explicit backed-enum rule on a column.
 *
 * @internal
 */
#[CoversNothing]
final class TypecastTest extends FeatureTestCase
{
    public function testColumnTypesRoundTripThroughTheDatabase(): void
    {
        $kernel = $this->kernel('EntityTypecast');

        $record = new TypedRecord();
        $record->active = true;
        $record->quantity = 42;
        $record->price = 19.99;
        $record->createdAt = new DateTimeImmutable('2026-12-03 10:20:30');
        $record->status = Status::Active;

        $kernel->ormFactory()->entityManager()->persist($record)->run();

        $found = $kernel->ormFactory()->orm()->getRepository(TypedRecord::class)->findByPK($record->id);

        self::assertInstanceOf(TypedRecord::class, $found);
        self::assertTrue($found->active);
        self::assertSame(42, $found->quantity);
        self::assertSame(19.99, $found->price);
        self::assertInstanceOf(DateTimeImmutable::class, $found->createdAt);
        self::assertSame('2026-12-03 10:20:30', $found->createdAt->format('Y-m-d H:i:s'));
        self::assertSame(Status::Active, $found->status);
    }
}
