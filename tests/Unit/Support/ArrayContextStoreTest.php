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

    public function testOnDestroyAfterDestroyIsIgnored(): void
    {
        $store = new ArrayContextStore();
        $store->destroy();

        $called = false;
        $store->onDestroy(static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
    }
}
