<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Morphed\BelongsToMorphed;

#[Entity(table: 'morph_avatars')]
class MorphedAvatar
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $url;

    #[BelongsToMorphed(target: AvatarHolderInterface::class)]
    public AvatarHolderInterface $owner;
}
