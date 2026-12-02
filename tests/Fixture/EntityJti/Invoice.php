<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityJti;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Inheritance\JoinedTable;

#[Entity(table: 'invoices')]
#[JoinedTable]
class Invoice extends Document
{
    #[Column(type: 'float', nullable: true)]
    protected ?float $total = null;
}
