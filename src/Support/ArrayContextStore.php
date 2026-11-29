<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Support;

use Closure;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;

/**
 * In-memory context store with explicit lifecycle control.
 *
 * Used in tests and in non-webman runtimes; `destroy()` replays the
 * `onDestroy` callbacks exactly once, mimicking the webman request end.
 */
final class ArrayContextStore implements ContextStoreInterface
{
    /** @var array<string, mixed> */
    private array $values = [];

    /** @var list<Closure> */
    private array $callbacks = [];

    private bool $destroyed = false;

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return \array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function onDestroy(Closure $callback): void
    {
        if ($this->destroyed) {
            return;
        }

        $this->callbacks[] = $callback;
    }

    /**
     * End the current context: replay the `onDestroy` callbacks exactly once
     * (in reverse registration order) and clear the stored values.
     */
    public function destroy(): void
    {
        if ($this->destroyed) {
            return;
        }

        $this->destroyed = true;

        foreach (array_reverse($this->callbacks) as $callback) {
            $callback();
        }

        $this->values = [];
    }
}
