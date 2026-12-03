<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityPromise;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Reference\Promise;
use Cycle\ORM\Reference\Reference;
use Cycle\ORM\Reference\ReferenceInterface;

/**
 * The `User|ReferenceInterface` union enables the promise loading of the
 * default proxy mapper: the property can carry an unresolved
 * {@see Promise} (lazy load on first access) or a plain
 * {@see Reference} instead of the entity.
 */
#[Entity(table: 'posts')]
class Post
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    #[BelongsTo(target: User::class)]
    public ReferenceInterface|User $user;
}
