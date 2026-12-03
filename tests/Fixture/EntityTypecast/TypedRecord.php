<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityTypecast;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

/**
 * Typecast round-trip fixture: scalar column types are typecast by
 * GenerateTypecast automatically, the backed enum via an explicit
 * column-level typecast rule.
 */
#[Entity(table: 'typed_records')]
class TypedRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'boolean')]
    public bool $active;

    #[Column(type: 'integer')]
    public int $quantity;

    #[Column(type: 'float')]
    public float $price;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'string', typecast: Status::class)]
    public Status $status;
}
