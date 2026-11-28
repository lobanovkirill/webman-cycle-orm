<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

/**
 * Read-only access to package settings.
 *
 * Decouples the domain services from the concrete configuration source
 * (webman `config()`, arrays in tests).
 */
interface SettingsInterface
{
    /**
     * Read a settings value using dot notation ("orm.entities").
     */
    public function get(string $key, mixed $default = null): mixed;
}
