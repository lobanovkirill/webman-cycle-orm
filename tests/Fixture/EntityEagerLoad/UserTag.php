<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Pivot entity for the User <-> Tag many-to-many relation.
 */
#[Entity(table: 'user_tags')]
class UserTag
{
    #[Column(type: 'primary')]
    public int $id;
}
