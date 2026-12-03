<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'tags')]
class Tag
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;
}
