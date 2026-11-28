<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Support;

use KLobanov\CycleOrm\Bootstrap;
use KLobanov\CycleOrm\Contract\SettingsInterface;

/**
 * webman adapter over the global `config()` helper (plugin namespace aware).
 */
final readonly class WebmanSettings implements SettingsInterface
{
    public function __construct(
        private string $prefix = 'plugin.' . Bootstrap::PLUGIN_NAME . '.config',
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return config($this->prefix === '' ? $key : "{$this->prefix}.{$key}", $default);
    }
}
