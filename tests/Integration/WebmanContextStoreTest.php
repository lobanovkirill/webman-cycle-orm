<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Support\WebmanContextStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use support\Context;

/**
 * @internal
 */
#[CoversClass(WebmanContextStore::class)]
final class WebmanContextStoreTest extends TestCase
{
    private WebmanContextStore $store;

    protected function setUp(): void
    {
        Context::destroy();

        $this->store = new WebmanContextStore();
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testHasGetSet(): void
    {
        self::assertFalse($this->store->has('key'));

        $this->store->set('key', 'value');

        self::assertTrue($this->store->has('key'));
        self::assertSame('value', $this->store->get('key'));
        self::assertSame('default', $this->store->get('missing', 'default'));
    }

    public function testOnDestroyFiresWhenTheContextEnds(): void
    {
        $calls = [];
        $this->store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'destroyed';
        });

        $this->store->set('key', new stdClass());

        Context::destroy();

        self::assertSame(['destroyed'], $calls);
        self::assertFalse($this->store->has('key'));
    }

    public function testDestroyEndsTheContextDeterministically(): void
    {
        $calls = [];
        $this->store->onDestroy(static function () use (&$calls): void {
            $calls[] = 'destroyed';
        });

        $this->store->set('key', new stdClass());

        $this->store->destroy();

        self::assertSame(['destroyed'], $calls);
        self::assertFalse($this->store->has('key'));
    }
}
