<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm;

use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use KLobanov\CycleOrm\Contract\OrmFactoryInterface;
use support\Container;

/**
 * Static convenience locator (webman-style, akin to `Db`/`Redis` helpers).
 *
 * Prefer constructor injection of {@see OrmFactoryInterface} or
 * {@see DatabaseProviderInterface} in application services; use this class
 * for quick prototyping, views and legacy code.
 */
final class Cycle
{
    public static function kernel(): Kernel
    {
        $kernel = Container::get(Kernel::class);
        \assert($kernel instanceof Kernel);

        return $kernel;
    }

    /**
     * Request-isolated ORM instance.
     */
    public static function orm(): ORMInterface
    {
        return self::ormFactory()->orm();
    }

    /**
     * Request-isolated EntityManager instance.
     */
    public static function em(): EntityManagerInterface
    {
        return self::ormFactory()->entityManager();
    }

    /**
     * Request-scoped database handle (pooled/per-context according to config).
     */
    public static function database(?string $name = null): DatabaseInterface
    {
        return self::kernel()->databaseManager()->database($name);
    }

    public static function ormFactory(): OrmFactoryInterface
    {
        return self::kernel()->ormFactory();
    }

    /**
     * Deterministically end the current context, releasing every database
     * lease registered in it (open transactions are rolled back first).
     *
     * HTTP requests do not need this — webman ends the context automatically.
     * Call it at the end of timer callbacks and custom Workerman process
     * iterations (ideally in a `finally` block), where no request lifecycle
     * exists and leases would otherwise be released only when the garbage
     * collector reclaims the coroutine context.
     *
     * Never call it in the middle of an HTTP request: it wipes the whole
     * webman context, including the current `Request`.
     */
    public static function destroyContext(): void
    {
        self::kernel()->contextStore()->destroy();
    }
}
