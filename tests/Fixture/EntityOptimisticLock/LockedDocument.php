<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityOptimisticLock;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\OptimisticLock;

/**
 * Optimistic-lock behavior fixture: every update of a stale copy must fail
 * with a ChangedVersionException instead of silently overwriting newer data.
 */
#[Entity(table: 'locked_documents')]
#[OptimisticLock(rule: OptimisticLock::RULE_INCREMENT)]
class LockedDocument
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $title;

    public int $version = 1;
}
