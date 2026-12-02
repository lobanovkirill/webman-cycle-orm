<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;

#[Entity(table: 'users')]
#[Index(columns: ['name'])]
class User
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;
}
