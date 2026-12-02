<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityFk;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\ForeignKey;

#[Entity(table: 'cities')]
#[ForeignKey(target: Country::class, innerKey: 'country_id')]
class City
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'int')]
    public int $country_id;
}
