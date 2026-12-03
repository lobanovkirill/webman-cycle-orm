<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityBehavior;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Timestamp behaviors fixture: `created_at` is filled on insert and
 * `updated_at` on every update by the cycle/entity-behavior listeners.
 */
#[Entity(table: 'timestamped_notes')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class TimestampedNote
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    public ?DateTimeImmutable $createdAt = null;

    public ?DateTimeImmutable $updatedAt = null;
}
