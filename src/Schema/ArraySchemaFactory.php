<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Schema;

use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;

/**
 * Builds the schema from a plain Cycle schema array (the "classic" mode).
 */
final readonly class ArraySchemaFactory implements SchemaFactoryInterface
{
    /**
     * @param array<string, mixed> $schema native Cycle ORM schema definition
     */
    public function __construct(private array $schema) {}

    public function build(): SchemaInterface
    {
        return new Schema($this->schema);
    }
}
