<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\Morphed\MorphedHasOne;

/**
 * Parent side of a morphed has-one pair; the keys are pinned explicitly to
 * match the child's belongsToMorphed defaults (`owner_id` / `owner_role`).
 */
#[Entity(table: 'morph_users')]
class MorphedUser implements AvatarHolderInterface
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $username;

    #[MorphedHasOne(target: MorphedAvatar::class, outerKey: 'owner_id', morphKey: 'owner_role')]
    public ?MorphedAvatar $avatar = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function setAvatar(string $url): MorphedAvatar
    {
        $avatar = new MorphedAvatar();
        $avatar->url = $url;
        $avatar->owner = $this;
        $this->avatar = $avatar;

        return $avatar;
    }
}
