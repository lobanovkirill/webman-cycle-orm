<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Cycle\Database\Exception\ConfigException;
use Cycle\Database\Exception\DriverException;
use Cycle\ORM\SchemaInterface;

/**
 * Produces a ready-to-use ORM schema.
 *
 * Implementations: array-based schema, attribute/annotation scanning
 * (`cycle/annotated`), cached decorator — any source is a drop-in replacement.
 *
 * @api
 */
interface SchemaFactoryInterface
{
    /**
     * @throws ConfigException when the schema cannot be built
     * @throws DriverException when the database metadata is not reachable
     */
    public function build(): SchemaInterface;
}
