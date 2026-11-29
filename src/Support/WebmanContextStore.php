<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Support;

use Closure;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;
use support\Context;

/**
 * webman adapter: request/coroutine scoped storage backed by `support\Context`.
 *
 * webman v2 runs every request inside a fiber; `Webman\Context::onDestroy()`
 * guarantees the release callbacks fire when the request/coroutine ends.
 */
final class WebmanContextStore implements ContextStoreInterface
{
    public function has(string $key): bool
    {
        return Context::has($key);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Context::get($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        Context::set($key, $value);
    }

    public function onDestroy(Closure $callback): void
    {
        Context::onDestroy($callback);
    }

    public function destroy(): void
    {
        Context::destroy();
    }
}
