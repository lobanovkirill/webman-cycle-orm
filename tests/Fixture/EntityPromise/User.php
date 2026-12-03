<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityPromise;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'users')]
class User
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;
}
