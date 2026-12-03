<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationOneToOne;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;

#[Entity(table: 'oo_passports')]
class Passport
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $number;

    #[BelongsTo(target: Person::class)]
    public Person $person;
}
