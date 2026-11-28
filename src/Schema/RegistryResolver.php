<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Schema;

use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Contract\RegistryProviderInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;

/**
 * Resolves the raw schema {@see Registry} behind a schema factory.
 *
 * Cached decorators are unwrapped transparently, so both the plain annotated
 * factory and `CachedSchemaFactory(AnnotatedSchemaFactory(...))` work.
 *
 * Returns `null` when the factory is not backed by a compilation pipeline
 * (e.g. the array schema mode) — commands report a meaningful error then.
 */
final class RegistryResolver
{
    public function resolve(SchemaFactoryInterface $factory): ?Registry
    {
        while ($factory instanceof CachedSchemaFactory) {
            $factory = $factory->inner();
        }

        return $factory instanceof RegistryProviderInterface ? $factory->registry() : null;
    }

    /**
     * Same as {@see resolve()}, but the registry is compiled from scratch —
     * required by the migrations generator, which diffs declared tables
     * against the live database state.
     */
    public function fresh(SchemaFactoryInterface $factory): ?Registry
    {
        while ($factory instanceof CachedSchemaFactory) {
            $factory = $factory->inner();
        }

        return $factory instanceof RegistryProviderInterface ? $factory->freshRegistry() : null;
    }
}
