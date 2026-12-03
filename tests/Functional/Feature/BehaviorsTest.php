<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use DateTimeImmutable;
use KLobanov\CycleOrm\Tests\Fixture\BehaviorContainer;
use KLobanov\CycleOrm\Tests\Fixture\EntityBehavior\TimestampedNote;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: entity behaviors (#[CreatedAt] / #[UpdatedAt]) executed
 * through the EventDrivenCommandGenerator wired by the OrmFactory.
 *
 * @internal
 */
#[CoversNothing]
final class BehaviorsTest extends FeatureTestCase
{
    public function testTimestampsAreMaintainedByTheBehaviorListeners(): void
    {
        $kernel = $this->kernel('EntityBehavior', new BehaviorContainer());

        $note = new TimestampedNote();
        $note->title = 'first';

        $kernel->ormFactory()->entityManager()->persist($note)->run();

        // created_at is filled on insert; the UpdatedAt listener fires on
        // create as well (its column is NOT NULL), so both are set here.
        self::assertInstanceOf(DateTimeImmutable::class, $note->createdAt);
        self::assertInstanceOf(DateTimeImmutable::class, $note->updatedAt);

        $createdAt = $note->createdAt;

        $note->title = 'second';
        $kernel->ormFactory()->entityManager()->persist($note)->run();

        self::assertGreaterThanOrEqual($createdAt, $note->updatedAt);
        self::assertSame($createdAt, $note->createdAt);

        // The values survive the database round-trip.
        $found = $kernel->ormFactory()->orm()->getRepository(TimestampedNote::class)->findByPK($note->id);

        self::assertInstanceOf(TimestampedNote::class, $found);
        self::assertInstanceOf(DateTimeImmutable::class, $found->createdAt);
        self::assertInstanceOf(DateTimeImmutable::class, $found->updatedAt);
    }
}
