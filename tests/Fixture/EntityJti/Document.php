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
    protected int $id;

    #[Column(type: 'string')]
    protected string $title;

    #[Column(type: 'string')]
    protected string $type;
}
