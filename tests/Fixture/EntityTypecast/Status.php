<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityTypecast;

enum Status: string
{
    case Active = 'active';
    case Archived = 'archived';
}
