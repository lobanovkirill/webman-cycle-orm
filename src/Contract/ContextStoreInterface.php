<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Contract;

use Closure;

/**
 * Minimal, framework-agnostic abstraction over a request/coroutine scoped context.
 *
 * In webman every HTTP request (and every coroutine) runs inside its own fiber,
 * therefore a context implementation is expected to isolate values per request
 * and to invoke `onDestroy` callbacks once the request/coroutine ends.
 */
interface ContextStoreInterface
{
    /**
     * Whether a value is bound to the given key in the current context.
     */
    public function has(string $key): bool;

    /**
     * Read a value from the current context.
     */
    public function get(string $key, mixed $default = null): mixed;

    /**
     * Bind a value to the given key in the current context.
     */
    public function set(string $key, mixed $value): void;

    /**
     * Register a callback executed when the current context (request/coroutine) ends.
     *
     * The callback MUST be invoked exactly once and MUST NOT be invoked if the
     * context outlives the current process shutdown.
     */
    public function onDestroy(Closure $callback): void;

    /**
     * End the current context deterministically: fire all `onDestroy` callbacks
     * exactly once and clear the stored values.
     *
     * HTTP requests get this automatically from webman (the response sender calls
     * `Context::destroy()` on both the success and the exception path). In timers
     * and custom Workerman processes nobody ends the context for you — call this
     * method explicitly (e.g. in a `finally` block) so database leases are
     * released at a predictable moment instead of at garbage-collection time.
     */
    public function destroy(): void;
}
