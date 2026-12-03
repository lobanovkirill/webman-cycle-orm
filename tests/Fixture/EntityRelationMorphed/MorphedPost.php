<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Morphed\MorphedHasMany;

/**
 * One of two parent types sharing the morphed `comments` relation. The outer
 * and morph keys are pinned explicitly so both parents and the child's
 * belongsToMorphed side resolve to the same `commentable_id` /
 * `commentable_role` columns.
 */
#[Entity(table: 'morph_posts')]
class MorphedPost implements CommentableInterface
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    /** @var array<MorphedComment> */
    #[MorphedHasMany(target: MorphedComment::class, outerKey: 'commentable_id', morphKey: 'commentable_role')]
    public array $comments = [];

    public function getId(): int
    {
        return $this->id;
    }

    public function addComment(string $text): MorphedComment
    {
        $comment = new MorphedComment();
        $comment->text = $text;
        $comment->commentable = $this;
        $this->comments[] = $comment;

        return $comment;
    }
}
