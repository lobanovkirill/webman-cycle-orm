<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationManyToMany;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'm2m_tags')]
class Tag
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    /**
     * Inverse side of {@see Article::$tags}: the relation itself is generated
     * from the `inverse` declaration on the source side, the property only
     * receives the hydrated collection.
     *
     * @var array<Article>
     */
    public array $articles = [];
}
