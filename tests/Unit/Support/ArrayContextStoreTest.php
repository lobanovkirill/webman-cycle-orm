<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Support;

use KLobanov\CycleOrm\Support\ArrayContextStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ArrayContextStore::class)]
final class ArrayContextStoreTest extends TestCase
{
    public function testHasGetSet(): void
    {
        $store = new ArrayContextStore();

        self::assertFalse($store->has('key'));
        self::assertSame('default', $store->get('key', 'default'));

        $store->set('key', 'value');

        self::assertTrue($store->has('key'));
        self::assertSame('value', $store->get('key'));
    }

    public function testDestroyReplaysCallbacksInReverseOrderExactlyOnce(): void
    {
        $store = new ArrayContextStore();
        $calls = [];

        $store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'first';
        });
        $store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'second';
        });

        $store->destroy();
        $store->destroy();

        self::assertSame(['second', 'first'], $calls);
    }

    public function testValuesAreClearedOnDestroy(): void
    {
        $store = new ArrayContextStore();
        $store->set('key', 'value');

        $store->destroy();

        self::assertFalse($store->has('key'));
    }

    public function testCallbackRegisteredAfterDestroyFiresOnNextDestroy(): void
    {
        $store = new ArrayContextStore();
        $store->destroy();

        $calls = 0;
        $store->onDestroy(static function () use (&$calls): void {
            ++$calls;
        });

        self::assertSame(0, $calls);

        $store->destroy();

        self::assertSame(1, $calls);
    }

    public function testStoreIsReusableAcrossContexts(): void
    {
        $store = new ArrayContextStore();
        $calls = [];

        $store->set('key', 'first');
        $store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'first';
        });

        $store->destroy();

        self::assertSame(['first'], $calls);
        self::assertFalse($store->has('key'));

        $store->set('key', 'second');
        $store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'second';
        });

        self::assertTrue($store->has('key'));
        self::assertSame('second', $store->get('key'));

        $store->destroy();

        // The first context's callback must not replay; the second one fires.
        self::assertSame(['first', 'second'], $calls);
        self::assertFalse($store->has('key'));
    }
}
