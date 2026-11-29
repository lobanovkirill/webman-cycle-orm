<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Minimal in-memory PSR-3 logger for assertions on plugin log records.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string|Stringable, context: array<array-key, mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => $message, 'context' => $context];
    }
}
