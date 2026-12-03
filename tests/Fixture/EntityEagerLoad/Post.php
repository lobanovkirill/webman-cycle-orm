<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad;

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

    /**
     * Default `load: 'lazy'`: the contrast case proving that only relations
     * marked `load: 'eager'` are loaded automatically.
     */
    #[BelongsTo(target: User::class)]
    public User $user;
}
