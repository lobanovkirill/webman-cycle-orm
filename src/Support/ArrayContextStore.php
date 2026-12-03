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
 *
 * The store is reusable: like `WebmanContextStore` after `Context::destroy()`,
 * it revives once the current context ends — `set()`/`onDestroy()` calls made
 * afterwards belong to the next context and are released by the next
 * `destroy()`. This keeps leases acquired after `destroy()` from leaking in
 * long-lived non-webman runtimes (timers, daemons) that reuse one store.
 */
final class ArrayContextStore implements ContextStoreInterface
{
    /** @var array<string, mixed> */
    private array $values = [];

    /** @var list<Closure> */
    private array $callbacks = [];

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
        $this->callbacks[] = $callback;
    }

    /**
     * End the current context: replay the `onDestroy` callbacks exactly once
     * (in reverse registration order) and clear the stored values. The store
     * is left in its initial state, ready for the next context.
     *
     * The callbacks are detached before being invoked: a re-entrant
     * `destroy()` (or a callback registering another callback) must not
     * replay them a second time.
     */
    public function destroy(): void
    {
        $callbacks = $this->callbacks;
        $this->callbacks = [];
        $this->values = [];

        foreach (array_reverse($callbacks) as $callback) {
            $callback();
        }
    }
}
