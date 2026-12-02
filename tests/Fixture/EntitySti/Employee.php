<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntitySti;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Inheritance\SingleTable;

#[Entity]
#[SingleTable]
class Employee extends Person
{
    #[Column(type: 'string', nullable: true)]
    protected ?string $position = null;
}
