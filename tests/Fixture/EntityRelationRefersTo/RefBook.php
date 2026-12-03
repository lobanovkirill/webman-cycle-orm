<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationRefersTo;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\RefersTo;

/**
 * RefersTo is the deferred counterpart of BelongsTo: the foreign key lives
 * on this (referring) side, but the reference is resolved with a follow-up
 * update instead of a hard "parent before child" dependency.
 */
#[Entity(table: 'ref_books')]
class RefBook
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    #[RefersTo(target: RefAuthor::class)]
    public RefAuthor $author;
}
