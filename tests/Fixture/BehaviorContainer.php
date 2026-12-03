<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

use Psr\Container\ContainerInterface;

/**
 * Minimal PSR-11 container for behavior tests: the entity-behavior
 * ListenerProvider autowires listener constructors through
 * yiisoft/injector, so the container only backs class dependencies.
 */
final class BehaviorContainer implements ContainerInterface
{
    public function get(string $id): mixed
    {
        return new $id();
    }

    public function has(string $id): bool
    {
        return class_exists($id);
    }
}
