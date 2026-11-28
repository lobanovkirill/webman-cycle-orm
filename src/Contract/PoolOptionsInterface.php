<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

/**
 * A value object exposing optional connection-pool parameters attached to a driver config.
 */
interface PoolOptionsInterface
{
    /**
     * @return array<string, float|int> pool options:
     *      min_connections, max_connections, wait_timeout, idle_timeout, heartbeat_interval
     */
    public function poolOptions(): array;
}
