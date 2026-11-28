<?php

declare(strict_types=1);

use Cycle\Database\Config\SQLite\FileConnectionConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;

$temp = sys_get_temp_dir() . '/webman-cycle-orm-integration';

return [
    'connection_source' => 'per-context',

    'database' => [
        'default' => 'default',
        'databases' => [
            'default' => ['connection' => 'sqlite'],
        ],
        'connections' => [
            'sqlite' => new SQLiteDriverConfig(
                connection: new FileConnectionConfig($temp . '/database.sqlite'),
            ),
        ],
    ],

    'orm' => [
        'mode' => 'annotated',
        'entities' => [
            // tests/Fixture/webman-app/config/plugin/klobanov/cycle-orm -> tests/Fixture/Entity
            dirname(__DIR__, 5) . '/Entity',
        ],
        'exclude_entities' => [],
        'schema' => [],
        'default_schema_classes' => [],
        'behaviors' => true,
        'schema_cache' => null,
    ],

    'migrations' => [
        'directory' => $temp . '/migrations',
        'table' => 'cycle_orm_migrations',
        'namespace' => 'IntegrationMigrations',
        'safe' => true,
        'vendor_directories' => [],
    ],

    'logger' => [
        'enabled' => false,
        'channel' => 'default',
        'level' => 'debug',
    ],
];
