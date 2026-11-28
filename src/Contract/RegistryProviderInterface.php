<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Cycle\ORM\SchemaInterface;
use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use RuntimeException;

/**
 * Exposes the raw schema registry produced by the compilation pipeline,
 * *before* it is turned into a runtime {@see SchemaInterface}.
 *
 * Implementations: the annotated factory (attribute scanning). Cached
 * decorators are transparently unwrapped by
 * {@see RegistryResolver}.
 *
 * @api
 */
interface RegistryProviderInterface
{
    /**
     * The registry (possibly cached between calls).
     *
     * @throws RuntimeException when the registry cannot be built (e.g. no entity directories)
     */
    public function registry(): Registry;

    /**
     * A registry compiled from scratch.
     *
     * Schema generators such as the migrations generator diff the declared
     * tables against the live database through the registry — a stale
     * registry would report changes that were already applied.
     *
     * @throws RuntimeException when the registry cannot be built (e.g. no entity directories)
     */
    public function freshRegistry(): Registry;
}
