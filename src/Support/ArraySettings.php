<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Support;

use KLobanov\CycleOrm\Contract\SettingsInterface;

/**
 * Plain array backed settings — used by tests and non-webman integrations.
 */
final readonly class ArraySettings implements SettingsInterface
{
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(private array $settings = []) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->settings;

        foreach (explode('.', $key) as $segment) {
            if (!\is_array($value) || !\array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}
