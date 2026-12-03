<?php

declare(strict_types=1);

/**
 * PHPStan stubs for the optional coroutine runtimes (ext-swoole / ext-swow).
 *
 * Only the symbols the test suite touches are declared; when the real
 * extension is loaded, PHPStan prefers the actual symbols over these stubs.
 */

namespace Swoole\Coroutine {
    final class Coroutine
    {
        public static function run(callable $callback): bool {}
    }
}

namespace Swow {
    final class Coroutine
    {
        public static function run(callable $callback): static {}
    }

    final class Channel
    {
        public function __construct(int $capacity = 1) {}

        public function push(mixed $data): void {}

        public function pop(): mixed {}
    }
}
