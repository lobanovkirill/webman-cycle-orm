<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseProviderInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionLease;
use KLobanov\CycleOrm\Contract\ConnectionSourceInterface;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;
use KLobanov\CycleOrm\Orm\FiberSafeContainerFactory;

/**
 * Coroutine-safe implementation of Cycle's {@see DatabaseProviderInterface}.
 *
 * A webman port of `Lzpeng\HyperfCycle\DatabaseManager`:
 * - one Database instance per request/coroutine (context isolation);
 * - the lease is released automatically when the context ends;
 * - the actual connection policy (fresh / pooled / process-shared) is a
 *   pluggable {@see ConnectionSourceInterface} strategy.
 *
 * The manager itself never holds connection state, so it is safe to keep it
 * in a service property — connections must still be acquired at call time,
 * never cached by user code.
 *
 * A lease is bound to the *current fiber's* context and is released when that
 * context ends. Never acquire connections inside short-lived helper fibers:
 * the lease would be released (rolling back any open transaction) as soon as
 * such a fiber is reclaimed. Cycle ORM's internal container resolutions are
 * kept in the caller's fiber by {@see FiberSafeContainerFactory}.
 */
final class DatabaseManager implements DatabaseProviderInterface
{
    public const CONTEXT_PREFIX = 'webman_cycle.database.';

    public function __construct(
        private readonly DatabaseConfig $config,
        private readonly ConnectionSourceInterface $source,
        private readonly ContextStoreInterface $store,
    ) {}

    public function database(?string $name = null): DatabaseInterface
    {
        $name ??= $this->config->getDefaultDatabase();

        $key = self::CONTEXT_PREFIX . $name;

        if (!$this->store->has($key)) {
            $lease = $this->source->lease($this->config, $name);

            $this->store->set($key, $lease);
            $this->store->onDestroy(static fn () => $lease->release());
        }

        /** @var ConnectionLease $lease */
        $lease = $this->store->get($key);

        return $lease->database();
    }

    public function config(): DatabaseConfig
    {
        return $this->config;
    }
}
