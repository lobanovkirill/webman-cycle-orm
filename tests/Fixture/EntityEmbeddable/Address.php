<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityEmbeddable;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Embeddable;

/**
 * Embeddable value object: its columns are merged into the owning entity's
 * table with the configured prefix.
 */
#[Embeddable(columnPrefix: 'addr_')]
final class Address
{
    #[Column(type: 'string')]
    public string $city;

    #[Column(type: 'string')]
    public string $street;
}
