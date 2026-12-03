<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Support;

use KLobanov\CycleOrm\Support\LevelFilterLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * @internal
 */
#[CoversClass(LevelFilterLogger::class)]
final class LevelFilterLoggerTest extends TestCase
{
    public function testMessagesBelowThresholdAreDropped(): void
    {
        $inner = new RecordingLogger();
        $logger = new LevelFilterLogger($inner, LogLevel::WARNING);

        $logger->debug('debug');
        $logger->info('info');
        $logger->notice('notice');
        $logger->warning('warning');
        $logger->error('error');

        self::assertSame(
            [[LogLevel::WARNING, 'warning'], [LogLevel::ERROR, 'error']],
            $inner->records
        );
    }

    public function testDebugThresholdPassesEverything(): void
    {
        $inner = new RecordingLogger();
        $logger = new LevelFilterLogger($inner);

        $logger->debug('debug');
        $logger->emergency('emergency');

        self::assertCount(2, $inner->records);
    }

    public function testUnknownLevelFallsBackToDebug(): void
    {
        $inner = new RecordingLogger();
        $logger = new LevelFilterLogger($inner, LogLevel::ERROR);

        // Unknown level is treated as debug and therefore dropped below the error threshold.
        $logger->log('unknown-level', 'message');
        $logger->error('error');

        self::assertSame([[LogLevel::ERROR, 'error']], $inner->records);
    }

    public function testStringableLevelIsNormalized(): void
    {
        $inner = new RecordingLogger();
        $logger = new LevelFilterLogger($inner, LogLevel::WARNING);

        $debug = new class implements Stringable {
            public function __toString(): string
            {
                return LogLevel::DEBUG;
            }
        };
        $error = new class implements Stringable {
            public function __toString(): string
            {
                return LogLevel::ERROR;
            }
        };

        // Before the fix an object level blew up with "Illegal offset type".
        $logger->log($debug, 'quiet');
        $logger->log($error, 'loud');

        self::assertSame([[LogLevel::ERROR, 'loud']], $inner->records);
    }

    public function testContextIsForwarded(): void
    {
        $inner = new RecordingLogger();
        $logger = new LevelFilterLogger($inner, LogLevel::DEBUG);

        $logger->info('message', ['key' => 'value']);

        self::assertSame([['key' => 'value']], $inner->contexts);
    }
}

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{0: string, 1: string|Stringable}> */
    public array $records = [];

    /** @var list<array<string, mixed>> */
    public array $contexts = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [$level, $message];
        $this->contexts[] = $context;
    }
}
