<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityFk;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'countries')]
class Country
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;
}
