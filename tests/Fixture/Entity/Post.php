<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;

#[Entity(table: 'posts')]
class Post
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    #[BelongsTo(target: User::class, nullable: true, fkAction: 'NO ACTION')]
    public ?User $user = null;
}
