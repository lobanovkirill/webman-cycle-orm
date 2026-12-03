<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Morphed\MorphedHasMany;

/**
 * Second parent type of the morphed `comments` relation: the same child
 * table stores comments of both posts and videos, discriminated by the
 * morph key.
 */
#[Entity(table: 'morph_videos')]
class MorphedVideo implements CommentableInterface
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $url;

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
