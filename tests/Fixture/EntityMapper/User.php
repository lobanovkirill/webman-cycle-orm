<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityMapper;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Entity without typed properties: columns are declared on the class level
 * and the data is carried by {@see CustomMapper} through {@see DataEntity}.
 */
#[Entity(mapper: CustomMapper::class, table: 'users')]
#[Column(type: 'primary', name: 'id', property: 'id')]
#[Column(type: 'string', name: 'name', property: 'name')]
class User extends DataEntity {}
