<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRepository;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(repository: ProductRepository::class, table: 'products')]
class Product
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $sku;

    #[Column(type: 'string')]
    public string $name;
}
