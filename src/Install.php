<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class Install
{
    public const bool WEBMAN_PLUGIN = true;

    /**
     * Env var that forces overwriting of already installed (possibly customized) files.
     */
    private const string ENV_FORCE = 'CYCLE_ORM_INSTALL_FORCE';

    /**
     * source (relative to the package root) => destination (relative to base_path()).
     *
     * @var array<string, string>
     */
    private static array $pathRelation = [
        'config/plugin/' . Bootstrap::PLUGIN_NAME . '/cycle-orm' => 'config/plugin/' . Bootstrap::PLUGIN_NAME . '/cycle-orm',
    ];

    public static function install(): void
    {
        self::installTo(base_path());
    }

    public static function uninstall(): void
    {
        self::uninstallFrom(base_path());
    }

    /**
     * Copies the plugin config into the host webman app.
     *
     * Existing files are never overwritten: the config is a template meant to be
     * customized by the application, and re-running composer update must not
     * clobber those customizations. To force a full overwrite (restore defaults),
     * set the CYCLE_ORM_INSTALL_FORCE env var to "1" (or "true"/"yes").
     */
    public static function installTo(string $basePath): void
    {
        foreach (self::$pathRelation as $source => $dest) {
            $destination = $basePath . '/' . $dest;
            $parent = \dirname($destination);

            if (!is_dir($parent)) {
                mkdir($parent, 0o777, true);
            }

            self::copyDir(self::packageRoot() . '/' . $source, $destination, self::forceOverwrite());
        }
    }

    public static function uninstallFrom(string $basePath): void
    {
        foreach (self::$pathRelation as $source => $dest) {
            $path = $basePath . '/' . $dest;

            if (is_dir($path)) {
                self::removeDir($path);
            }
        }
    }

    private static function packageRoot(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * @param bool $overwrite when false, existing destination files are kept untouched
     */
    private static function copyDir(string $source, string $dest, bool $overwrite): void
    {
        if (!is_dir($source)) {
            return;
        }

        if (!is_dir($dest)) {
            mkdir($dest, 0o777, true);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                $target = $dest . '/' . $iterator->getSubPathName();

                if (!is_dir($target)) {
                    mkdir($target, 0o777, true);
                }

                continue;
            }

            $target = $dest . '/' . $iterator->getSubPathName();

            if (!$overwrite && file_exists($target)) {
                continue;
            }

            copy($item->getPathname(), $target);
        }
    }

    private static function forceOverwrite(): bool
    {
        $value = getenv(self::ENV_FORCE);

        return $value !== false && !\in_array(strtolower((string) $value), ['', '0', 'false', 'no', 'off'], true);
    }

    private static function removeDir(string $dir): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
