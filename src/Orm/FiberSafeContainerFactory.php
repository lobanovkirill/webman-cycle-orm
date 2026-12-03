<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Orm;

use ReflectionProperty;
use Spiral\Core\Container;
use Spiral\Core\ContainerScope;
use Spiral\Core\FactoryInterface;
use Throwable;

/**
 * A {@see FactoryInterface} for Cycle's ORM `Factory` that keeps container
 * resolutions in the *current* fiber.
 *
 * Why this exists: Cycle's `Factory` builds mappers and sources through a
 * `Spiral\Core\Container`. When `Container::make()` runs inside a fiber and
 * the `ContainerScope` has not been entered, Spiral wraps the call into a
 * temporary nested fiber (`ContainerScope::runScope()`). Under webman's Fiber
 * event loop that temporary fiber gets its own empty request context
 * (`Workerman\Coroutine\Context\Fiber` keys the context by the current fiber),
 * so anything registered via `Context::onDestroy()` inside it — most notably
 * the database connection lease acquired while a mapper resolves its source —
 * is released as soon as the temporary fiber is destroyed. That destruction
 * happens by plain refcounting the moment `runScope()` returns, i.e. in the
 * middle of `EntityManager::run()`: the lease release rolls back the open
 * transaction (and, with the pooled source, returns the connection to the
 * pool while the ORM is still writing through it), surfacing as foreign-key
 * violations or silently lost writes on the first request of every worker.
 *
 * Pinning `ContainerScope::$container` to the wrapped container for the
 * duration of `make()` makes `Container::make()` take its direct
 * "scope already entered" branch, so no temporary fiber is ever created and
 * every lease lands in the caller's (request) context. The previous scope
 * value is restored afterwards, which keeps the adapter reentrant and safe
 * when several kernels coexist in one process (tests).
 *
 * If a future spiral/core release renames or retypes `ContainerScope::$container`,
 * the adapter degrades to plain `make()` calls (the pre-fix behavior) instead
 * of crashing — the property is probed once and the outcome is memoized.
 */
final class FiberSafeContainerFactory implements FactoryInterface
{
    private static ?ReflectionProperty $scopeProperty = null;

    private static bool $scopeProbed = false;

    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * @param array<array-key, mixed> $parameters
     */
    public function make(string $alias, array $parameters = []): mixed
    {
        $scope = self::scopeProperty();

        if ($scope === null || $scope->getValue() === $this->container) {
            return $this->container->make($alias, $parameters);
        }

        $previous = $scope->getValue();
        $scope->setValue(null, $this->container);

        try {
            return $this->container->make($alias, $parameters);
        } finally {
            $scope->setValue(null, $previous);
        }
    }

    private static function scopeProperty(): ?ReflectionProperty
    {
        if (self::$scopeProbed) {
            return self::$scopeProperty;
        }

        self::$scopeProbed = true;

        try {
            $property = new ReflectionProperty(ContainerScope::class, 'container');

            if ($property->isStatic()) {
                self::$scopeProperty = $property;
            }
        } catch (Throwable) {
            // spiral/core internals changed — degrade to unscoped make() calls.
        }

        return self::$scopeProperty;
    }
}
