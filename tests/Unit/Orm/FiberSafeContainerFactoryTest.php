<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Orm;

use Fiber;
use KLobanov\CycleOrm\Orm\FiberSafeContainerFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spiral\Core\Container;
use Spiral\Core\ContainerScope;
use stdClass;

/**
 * @internal
 */
#[CoversClass(FiberSafeContainerFactory::class)]
final class FiberSafeContainerFactoryTest extends TestCase
{
    public function testMakeResolvesClassesAndBindings(): void
    {
        $container = new Container();
        $container->bind('probe', static fn (): stdClass => new stdClass());

        $factory = new FiberSafeContainerFactory($container);

        self::assertInstanceOf(stdClass::class, $factory->make('probe'));
        self::assertInstanceOf(stdClass::class, $factory->make(stdClass::class));
    }

    public function testMakeDoesNotLeaveTheCurrentFiber(): void
    {
        $container = new Container();

        $observed = null;
        $container->bind('probe', static function () use (&$observed): stdClass {
            $observed = Fiber::getCurrent();

            return new stdClass();
        });

        $factory = new FiberSafeContainerFactory($container);

        $fiber = new Fiber(static fn (): mixed => $factory->make('probe'));
        $fiber->start();

        // A plain Container::make() would have wrapped the resolution into a
        // temporary nested fiber (ContainerScope::runScope) — the whole point
        // of the adapter is that the resolver runs in the caller's fiber.
        self::assertSame($fiber, $observed);
    }

    public function testContainerScopeIsRestoredAfterMake(): void
    {
        $container = new Container();
        $factory = new FiberSafeContainerFactory($container);

        self::assertNull(ContainerScope::getContainer());

        $factory->make(stdClass::class);

        self::assertNull(ContainerScope::getContainer());
    }

    public function testForeignScopeIsPreservedAndPinnedOnlyForTheDurationOfMake(): void
    {
        $container = new Container();
        $foreign = new Container();

        $observedDuringMake = null;
        $container->bind('probe', static function () use (&$observedDuringMake, $container): stdClass {
            $observedDuringMake = ContainerScope::getContainer() === $container;

            return new stdClass();
        });

        $factory = new FiberSafeContainerFactory($container);

        ContainerScope::runScope($foreign, static function () use ($factory, &$observedDuringMake, $foreign): void {
            $factory->make('probe');

            // The foreign scope is back in charge as soon as make() returns.
            self::assertSame($foreign, ContainerScope::getContainer());
            self::assertTrue($observedDuringMake);
        });
    }

    public function testNestedMakeCallsStayInTheSameFiber(): void
    {
        $container = new Container();

        $observed = [];
        $container->bind('inner', static function () use (&$observed): stdClass {
            $observed['inner'] = Fiber::getCurrent();

            return new stdClass();
        });

        $factory = new FiberSafeContainerFactory($container);
        $container->bind('outer', static function () use (&$observed, $factory): stdClass {
            $observed['outer'] = Fiber::getCurrent();
            $factory->make('inner');

            return new stdClass();
        });

        $fiber = new Fiber(static fn (): mixed => $factory->make('outer'));
        $fiber->start();

        self::assertSame($fiber, $observed['outer']);
        self::assertSame($fiber, $observed['inner']);
    }
}
