<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Morphed\BelongsToMorphed;

/**
 * Child side of the morphed relation: `commentable_id` + `commentable_role`
 * (the attribute defaults for the relation name `commentable`) point at any
 * {@see CommentableInterface} implementation.
 */
#[Entity(table: 'morph_comments')]
class MorphedComment
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $text;

    #[BelongsToMorphed(target: CommentableInterface::class)]
    public CommentableInterface $commentable;
}
