<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Database;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use KLobanov\CycleOrm\Config\DatabaseConfig;
use KLobanov\CycleOrm\Contract\ConnectionLease;
use KLobanov\CycleOrm\Database\AbstractConnectionSource;
use KLobanov\CycleOrm\Tests\Fixture\CollectingLogger;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(AbstractConnectionSource::class)]
final class AbstractConnectionSourceTest extends TestCase
{
    public function testOpenTransactionRollbackIsLoggedAsWarning(): void
    {
        $logger = new CollectingLogger();
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('isConnected')->willReturn(true);
        $driver->method('getTransactionLevel')->willReturn(1);
        $driver->expects(self::once())->method('rollbackTransaction');

        $this->source($logger)->exposeRollback($this->database($driver));

        self::assertSame([LogLevel::WARNING], array_column($logger->records, 'level'));
        self::assertStringContainsString('did you forget to commit', (string)$logger->records[0]['message']);
    }

    public function testRollbackFailureIsSwallowedAndLoggedAsError(): void
    {
        $logger = new CollectingLogger();
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('isConnected')->willReturn(true);
        $driver->method('getTransactionLevel')->willReturn(1);
        $driver->method('rollbackTransaction')->willThrowException(new RuntimeException('server has gone away'));

        // Must not throw: a broken rollback during release never escapes.
        $this->source($logger)->exposeRollback($this->database($driver));

        self::assertSame([LogLevel::ERROR], array_column($logger->records, 'level'));
        self::assertStringContainsString('Failed to rollback', (string)$logger->records[0]['message']);
        self::assertSame('server has gone away', $logger->records[0]['context']['error'] ?? null);
    }

    public function testNoTransactionMeansNoRollbackAndNoLogs(): void
    {
        $logger = new CollectingLogger();
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('isConnected')->willReturn(true);
        $driver->method('getTransactionLevel')->willReturn(0);
        $driver->expects(self::never())->method('rollbackTransaction');

        $this->source($logger)->exposeRollback($this->database($driver));

        self::assertSame([], $logger->records);
    }

    public function testDisconnectedDriverIsLeftUntouched(): void
    {
        $logger = new CollectingLogger();
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('isConnected')->willReturn(false);
        $driver->expects(self::never())->method('rollbackTransaction');

        $this->source($logger)->exposeRollback($this->database($driver));

        self::assertSame([], $logger->records);
    }

    private function source(CollectingLogger $logger): ExposedConnectionSource
    {
        return new ExposedConnectionSource($logger);
    }

    private function database(DriverInterface $driver): DatabaseInterface
    {
        $database = $this->createMock(DatabaseInterface::class);
        $database->method('getDriver')->willReturn($driver);
        $database->method('getName')->willReturn('default');

        return $database;
    }
}

/**
 * Test double exposing the protected rollback guard of the abstract source.
 */
final class ExposedConnectionSource extends AbstractConnectionSource
{
    public function exposeRollback(DatabaseInterface $database): void
    {
        $this->rollbackIfInTransaction($database);
    }

    public function lease(DatabaseConfig $config, string $database): ConnectionLease
    {
        throw new RuntimeException('not used in this test');
    }
}
