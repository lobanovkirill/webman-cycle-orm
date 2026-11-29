<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit;

use KLobanov\CycleOrm\Install;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Install::class)]
final class InstallTest extends TestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir() . '/cycle-orm-install-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        putenv('CYCLE_ORM_INSTALL_FORCE');

        if (is_dir($this->basePath)) {
            Install::uninstallFrom($this->basePath);
            rmdir($this->basePath . '/config/plugin/klobanov');
            rmdir($this->basePath . '/config/plugin');
            rmdir($this->basePath . '/config');
            rmdir($this->basePath);
        }
    }

    public function testInstallCopiesPluginConfigIntoHostApp(): void
    {
        Install::installTo($this->basePath);

        $dest = $this->basePath . '/config/plugin/klobanov/cycle-orm';

        self::assertFileExists($dest . '/app.php');
        self::assertFileExists($dest . '/bootstrap.php');
        self::assertFileExists($dest . '/command.php');
        self::assertFileExists($dest . '/config.php');

        // Regression guard: the destination path must never be built from the
        // dot-notation plugin name ("klobanov.cycle-orm").
        self::assertDirectoryDoesNotExist($this->basePath . '/config/plugin/klobanov.cycle-orm');
    }

    public function testInstallKeepsExistingFilesUntouched(): void
    {
        $dest = $this->basePath . '/config/plugin/klobanov/cycle-orm';
        mkdir($dest, 0o777, true);
        file_put_contents($dest . '/config.php', '<?php return ["customized" => true];');

        Install::installTo($this->basePath);

        self::assertSame('<?php return ["customized" => true];', file_get_contents($dest . '/config.php'));
        self::assertFileExists($dest . '/app.php');
    }

    public function testInstallOverwritesExistingFilesWhenForced(): void
    {
        $dest = $this->basePath . '/config/plugin/klobanov/cycle-orm';
        mkdir($dest, 0o777, true);
        file_put_contents($dest . '/config.php', '<?php return ["customized" => true];');

        putenv('CYCLE_ORM_INSTALL_FORCE=1');
        Install::installTo($this->basePath);

        self::assertStringEqualsFile(
            \dirname(__DIR__, 2) . '/config/plugin/klobanov/cycle-orm/config.php',
            (string)file_get_contents($dest . '/config.php'),
        );
    }

    public function testUninstallRemovesInstalledConfig(): void
    {
        Install::installTo($this->basePath);

        Install::uninstallFrom($this->basePath);

        self::assertDirectoryDoesNotExist($this->basePath . '/config/plugin/klobanov/cycle-orm');
    }
}
