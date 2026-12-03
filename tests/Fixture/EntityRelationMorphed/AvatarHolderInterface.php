<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed;

/**
 * Contract for every entity type that can own a morphed avatar.
 */
interface AvatarHolderInterface
{
    public function getId(): int;
}
