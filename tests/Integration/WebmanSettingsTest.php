<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration;

use KLobanov\CycleOrm\Support\WebmanSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Webman\Config;

/**
 * @internal
 */
#[CoversClass(WebmanSettings::class)]
final class WebmanSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        Config::clear();
        Config::load(__DIR__ . '/../Fixture/webman-app/config');
    }

    public function testReadsPluginConfigViaDotNotation(): void
    {
        $settings = new WebmanSettings();

        self::assertSame('per-context', $settings->get('connection_source'));
        self::assertSame('annotated', $settings->get('orm.mode'));
        self::assertNotEmpty($settings->get('orm.entities'));
        self::assertSame('cycle_orm_migrations', $settings->get('migrations.table'));
        self::assertTrue($settings->get('migrations.safe'));
    }

    public function testReturnsDefaultForMissingKeys(): void
    {
        $settings = new WebmanSettings();

        self::assertSame('fallback', $settings->get('orm.missing_key', 'fallback'));
        self::assertNull($settings->get('unknown_section.key'));
    }

    public function testEmptyPrefixReadsGlobalConfig(): void
    {
        $settings = new WebmanSettings('');

        self::assertSame('per-context', $settings->get('plugin.klobanov.cycle-orm.config.connection_source'));
    }
}
