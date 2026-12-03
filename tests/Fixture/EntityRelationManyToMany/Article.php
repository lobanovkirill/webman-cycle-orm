<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationManyToMany;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Inverse;
use Cycle\Annotated\Annotation\Relation\ManyToMany;

/**
 * Source side of a many-to-many pair: the pivot rows in `m2m_article_tags`
 * are created and removed by the ORM as the collection changes.
 */
#[Entity(table: 'm2m_articles')]
class Article
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    /** @var array<Tag> */
    #[ManyToMany(
        target: Tag::class,
        through: ArticleTag::class,
        inverse: new Inverse(as: 'articles', type: 'manyToMany'),
    )]
    public array $tags = [];

    public function addTag(string $name): Tag
    {
        $tag = new Tag();
        $tag->name = $name;
        $this->tags[] = $tag;

        return $tag;
    }

    public function removeTag(Tag $tag): void
    {
        $this->tags = array_values(array_filter(
            $this->tags,
            static fn (Tag $candidate): bool => $candidate !== $tag,
        ));
    }
}
