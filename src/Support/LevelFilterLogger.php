<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Support;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Filters log records below the configured severity (e.g. hide SQL `debug`
 * noise in production while keeping warnings/errors).
 *
 * PSR-3 allows the level to be any `Stringable`, not only a plain string —
 * such levels are normalized to a string before the threshold comparison
 * (an object used as an array offset would throw a `TypeError`).
 */
final class LevelFilterLogger extends AbstractLogger
{
    private const array ORDER = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    private readonly int $threshold;

    public function __construct(
        private readonly LoggerInterface $inner,
        string $level = LogLevel::DEBUG,
    ) {
        $this->threshold = self::ORDER[$level] ?? self::ORDER[LogLevel::DEBUG];
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($level instanceof Stringable) {
            $level = (string) $level;
        }

        if ((self::ORDER[$level] ?? self::ORDER[LogLevel::DEBUG]) < $this->threshold) {
            return;
        }

        $this->inner->log($level, $message, $context);
    }
}
