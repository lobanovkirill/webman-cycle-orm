<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\RenderCommand;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @internal
 */
#[CoversClass(RenderCommand::class)]
final class RenderCommandTest extends CommandTestCase
{
    public function testRendersFullSchemaAsPlainText(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new RenderCommand(), $kernel, ['--format' => 'plain']);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('user', $tester->getDisplay());
        self::assertStringContainsString('post', $tester->getDisplay());
    }

    public function testFiltersRolesAndWarnsAboutUnknownOnes(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new RenderCommand(), $kernel, [
            'roles' => ['user', 'missing-role'],
            '--format' => 'plain',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('missing-role', $tester->getDisplay());
        self::assertStringNotContainsString('posts', $tester->getDisplay());
    }

    public function testWritesPhpSchemaToFile(): void
    {
        $kernel = $this->kernel();
        $output = Sqlite::freshDirectory('render-' . bin2hex(random_bytes(4))) . '/nested/schema.php';

        $tester = $this->runCommand(new RenderCommand(), $kernel, [
            '--format' => 'php',
            '--output' => $output,
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertFileExists($output);
        self::assertStringContainsString("'user'", (string)file_get_contents($output));
    }

    public function testUnsupportedFormatFails(): void
    {
        $kernel = $this->kernel();

        $tester = $this->runCommand(new RenderCommand(), $kernel, ['--format' => 'yaml']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('isn\'t supported', $tester->getDisplay());
    }
}
