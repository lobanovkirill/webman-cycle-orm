<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Command\Database\ListCommand;
use KLobanov\CycleOrm\Command\SyncCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use support\Context;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs console commands the way webman/console does — with the kernel resolved
 * lazily from the real webman container (no test kernel injection).
 * @internal
 */
#[CoversClass(ListCommand::class)]
#[CoversClass(SyncCommand::class)]
final class CommandContainerTest extends TestCase
{
    protected function setUp(): void
    {
        WebmanApp::boot();
    }

    protected function tearDown(): void
    {
        Context::destroy();
    }

    public function testCommandResolvesKernelFromTheWebmanContainer(): void
    {
        $tester = new CommandTester(new SyncCommand());
        $tester->execute(['--force' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('Done.', $tester->getDisplay());

        // The sync actually happened in the integration database.
        $tester = new CommandTester(new ListCommand());
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('users', $tester->getDisplay());
        self::assertStringContainsString('posts', $tester->getDisplay());
    }
}
