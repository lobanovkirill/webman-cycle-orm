<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEmbeddable;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Embedded;

#[Entity(table: 'companies')]
class Company
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Embedded(target: Address::class)]
    public Address $address;
}
