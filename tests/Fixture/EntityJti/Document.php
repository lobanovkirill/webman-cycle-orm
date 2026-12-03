<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityJti;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Inheritance\DiscriminatorColumn;

#[Entity(table: 'documents')]
#[DiscriminatorColumn(name: 'type')]
class Document
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    #[Column(type: 'string')]
    public string $type;
}
