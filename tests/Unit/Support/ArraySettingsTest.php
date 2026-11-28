<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Support;

use KLobanov\CycleOrm\Support\ArraySettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ArraySettings::class)]
final class ArraySettingsTest extends TestCase
{
    public function testGetReturnsNestedValue(): void
    {
        $settings = new ArraySettings(['orm' => ['mode' => 'annotated', 'behaviors' => true]]);

        self::assertSame('annotated', $settings->get('orm.mode'));
        self::assertTrue($settings->get('orm.behaviors'));
    }

    public function testGetReturnsDefaultForMissingKey(): void
    {
        $settings = new ArraySettings(['orm' => ['mode' => 'array']]);

        self::assertSame('fallback', $settings->get('orm.schema_cache', 'fallback'));
        self::assertNull($settings->get('unknown.deep.key'));
        self::assertNull($settings->get('orm.missing'));
    }

    public function testGetScalarIntermediateReturnsDefault(): void
    {
        $settings = new ArraySettings(['orm' => 'scalar']);

        self::assertSame('default', $settings->get('orm.mode', 'default'));
    }

    public function testEmptySettings(): void
    {
        $settings = new ArraySettings();

        self::assertNull($settings->get('anything'));
        self::assertSame(42, $settings->get('anything', 42));
    }
}
