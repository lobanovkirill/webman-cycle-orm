<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Bootstrap;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use support\Context;
use Webman\Config;

/**
 * Boots a minimal webman runtime (config + container + Bootstrap) against the
 * fixture application in tests/Fixture/webman-app.
 */
final class WebmanApp
{
    public const string TEMP_DIR = '/webman-cycle-orm-integration';
    private const string CONFIG_DIR = __DIR__ . '/../Fixture/webman-app/config';

    /**
     * Wipes the integration SQLite file/migrations and boots (or re-boots) the plugin.
     */
    public static function boot(): void
    {
        $temp = sys_get_temp_dir() . self::TEMP_DIR;

        if (is_dir($temp)) {
            Sqlite::removeDirectory($temp);
        }

        mkdir($temp . '/migrations', 0o775, true);

        Context::destroy();

        Config::clear();
        Config::load(self::CONFIG_DIR);

        Bootstrap::start(null);
    }
}
