<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Contract;

use Cycle\Database\DatabaseInterface;
use KLobanov\CycleOrm\Contract\ConnectionLease;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(ConnectionLease::class)]
final class ConnectionLeaseTest extends TestCase
{
    public function testReleaseRunsReleaserExactlyOnce(): void
    {
        $database = $this->createMock(DatabaseInterface::class);
        $calls = 0;

        $lease = new ConnectionLease($database, static function () use (&$calls): void {
            ++$calls;
        });

        self::assertFalse($lease->isReleased());
        self::assertSame($database, $lease->database());

        $lease->release();
        $lease->release();

        self::assertTrue($lease->isReleased());
        self::assertSame(1, $calls);
    }
}
