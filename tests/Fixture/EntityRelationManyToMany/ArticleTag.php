<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationManyToMany;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Minimal pivot entity for the Article <-> Tag many-to-many relation: the
 * `article_id` / `tag_id` columns and their foreign keys are created by the
 * schema generator from the relation definition.
 */
#[Entity(table: 'm2m_article_tags')]
class ArticleTag
{
    #[Column(type: 'primary')]
    public int $id;
}
