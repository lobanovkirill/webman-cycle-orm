<?php

declare(strict_types=1);

use Cycle\Database\Config\Postgres\TcpConnectionConfig;
use Cycle\Database\Config\SQLite\FileConnectionConfig;
use KLobanov\CycleOrm\Config\MySQLDriverConfig;
use KLobanov\CycleOrm\Config\PostgresDriverConfig;
use KLobanov\CycleOrm\Config\SQLiteDriverConfig;

$env = static fn (string $key, mixed $default = null): mixed => getenv($key) !== false ? getenv($key) : $default;

return [
    // How database connections are acquired by each request/coroutine:
    //   per-context     - a new connection per request, released on request end (safest)
    //   pooled          - coroutine-safe pool reuse (recommended for production)
    //   process-shared  - one connection per process (fastest, only for blocking PDO)
    'connection_source' => $env('DB_CONNECTION_SOURCE', 'pooled'),

    // Pool options for the `pooled` source (can be overridden per connection).
    'pool' => [
        'min_connections' => (int)$env('DB_MIN_CONNECTIONS', 1),
        'max_connections' => (int)$env('DB_MAX_CONNECTIONS', 10),
        'wait_timeout' => (float)$env('DB_WAIT_TIMEOUT', 3.0),
        'idle_timeout' => (float)$env('DB_IDLE_TIMEOUT', 60.0),
        'heartbeat_interval' => (float)$env('DB_HEARTBEAT_INTERVAL', 50.0),
    ],

    // Cycle DatabaseProvider configuration (native format).
    'database' => [
        'default' => 'default',
        'aliases' => [],
        'databases' => [
            'default' => ['connection' => $env('DB_CONNECTION', 'sqlite')],
        ],
        'connections' => [
            'sqlite' => new SQLiteDriverConfig(
                connection: new FileConnectionConfig(runtime_path('cycle-orm/database.sqlite')),
                queryCache: true,
            ),
            //             'mysql' => new MySQLDriverConfig(
            //                 connection: new \Cycle\Database\Config\MySQL\TcpConnectionConfig(
            //                     database: $env('DB_MYSQL_DATABASE', 'webman'),
            //                     host: $env('DB_MYSQL_HOST', '127.0.0.1'),
            //                     port: (int) $env('DB_MYSQL_PORT', 3306),
            //                     charset: $env('DB_MYSQL_CHARSET', 'utf8mb4'),
            //                     user: $env('DB_MYSQL_USER', 'root'),
            //                     password: $env('DB_MYSQL_PASSWORD', ''),
            //                 ),
            //                 reconnect: true,
            //                 queryCache: true,
            //                 poolOptions: [
            //                     'max_connections' => 20,
            //                 ],
            //             ),
            //             'postgres' => new PostgresDriverConfig(
            //                 connection: new TcpConnectionConfig(
            //                     database: $env('DB_PG_DATABASE', 'webman'),
            //                     host: $env('DB_PG_HOST', '127.0.0.1'),
            //                     port: (int) $env('DB_PG_PORT', 5432),
            //                     user: $env('DB_PG_USER', 'postgres'),
            //                     password: $env('DB_PG_PASSWORD', ''),
            //                 ),
            //             ),
        ],
    ],

    // ORM configuration.
    'orm' => [
        // 'annotated' — scan `entities` directories for PHP attributes / docblock annotations
        // 'array'     — use the plain `schema` array below
        'mode' => 'annotated',

        // Directories scanned for entities/embeddings (annotated mode).
        'entities' => [
            app_path('model'),
        ],
        'exclude_entities' => [],

        // Plain Cycle schema (array mode).
        'schema' => [],

        // Default schema fragments applied to every entity.
        'default_schema_classes' => [],

        // Enable cycle/entity-behavior listeners (#[CreatedAt], #[UpdatedAt], …).
        'behaviors' => true,

        // Compile the schema once at deploy time (`php webman cycle:schema:dump`).
        // Set to null to disable caching and always compile at worker start.
        'schema_cache' => runtime_path('cycle-orm/schema.php'),
    ],

    // Versioned migrations (`cycle-orm/migrations`): cycle:migrate, cycle:rollback,
    // cycle:migrate:status, cycle:migrate:generate.
    'migrations' => [
        // Where migration files are stored and generated. MUST be set.
        'directory' => base_path('database/cycle-orm/migrations'),

        // Table tracking executed migrations.
        'table' => 'cycle_orm_migrations',

        // Namespace of generated migration classes (files are require_once'd,
        // composer autoloading is not required, but you may add it for the IDE).
        'namespace' => 'Database\CycleOrm\Migrations',

        // true -> run migrations without confirmation prompts.
        'safe' => false,

        // Extra read-only migration directories (e.g. from vendor packages).
        'vendor_directories' => [],
    ],

    // `make:entity` scaffolding.
    'make' => [
        // entity directory (longest match wins) => namespace
        'namespace_map' => [
            app_path('model') => 'app\model',
        ],
    ],

    // SQL query logging through webman's `support\Log`.
    'logger' => [
        'enabled' => (bool)$env('DB_QUERY_LOG', false),
        'channel' => 'default',
        'level' => 'debug', // debug | info | notice | warning | error | critical | alert | emergency
    ],
];
