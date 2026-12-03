# AGENTS.md — klobanov/webman-cycle-orm

Guidance for AI coding agents working in this repository.

## Project overview

This is a **PHP 8.4 library** (`klobanov/webman-cycle-orm`) that integrates
**Cycle ORM 2.x** into **webman** (the Workerman-based PHP framework). It is not an
application — it is a webman plugin/package providing:

- Coroutine-safe database access for long-running webman workers: `DatabaseManager`
  implements Cycle's `DatabaseProviderInterface` with per-request/coroutine connection
  isolation (a webman port of `Lzpeng\HyperfCycle\DatabaseManager`).
- Pluggable connection strategies: per-context, pooled (Workerman coroutine pool),
  process-shared — selected via the `connection_source` config key.
- Versioned migrations via `cycle/migrations` (`MigrationManager`).
- Schema compilation: annotated mode (PHP 8 attributes via `cycle/annotated`) or plain
  array mode, with an optional on-disk schema cache (`CachedSchemaFactory`).
- Console commands: the `cycle:*` family (sync, schema dump/render, db introspection,
  migrations).
- A static facade `KLobanov\CycleOrm\Cycle` (webman-style locator, akin to `Db`/`Redis`
  helpers) — constructor injection of the contracts is preferred in application code.

Namespace: `KLobanov\CycleOrm\` → `src/` (PSR-4). Tests namespace:
`KLobanov\CycleOrm\Tests\` → `tests/`.

## Key configuration files

- `composer.json` — package manifest, autoload, scripts (`test`, `stan`), dependencies.
- `config/plugin/klobanov/cycle-orm/` — the plugin config shipped to consumers
  (copied into the host webman app by `src/Install.php` on `composer install`):
  - `config.php` — main settings (connection source, pool options, `database` in native
    Cycle format, `orm`, `migrations`, `logger`). Reads env vars `DB_*`.
  - `bootstrap.php` — registers `Bootstrap::class` (worker-start hook).
  - `command.php` — registers console commands (`SyncCommand`).
  - `app.php` — plugin enable flag.
- `phpunit.xml.dist` / `phpunit.xml` — PHPUnit 13.4 config (Unit + Functional +
  Integration suites, bootstrap `tests/bootstrap.php`, `failOnRisky`/`failOnWarning`
  = true, `<source>` over `src` for coverage). The `.dist` template is committed;
  a local `phpunit.xml` is gitignored.
- `Makefile` — docker-compose shortcuts: `make install`, `make test`
  (all suites), `make test-unit` / `make test-functional` / `make test-integration`,
  `make test-mysql` / `make test-mariadb` / `make test-postgres` (server-database
  tests against opt-in compose services; the filter also covers the
  relation/inheritance matrices and the non-HTTP context test), `make test-{mysql,mariadb,postgres}-swoole` /
  `make test-{mysql,mariadb,postgres}-swow` (the same server-database tests in
  the coroutine images), `make test-swoole` / `make test-swow`
  (full suite in images with the coroutine extensions), `make stan`,
  `make lint` (phplint + php-cs-fixer dry-run), `make fix-style`,
  `make sh`, `make build`.
- `.php-cs-fixer.php` / `.phplint.yml` — code style (PER-CS + PhpCsFixer rules)
  and linter configs; caches go to `var/` (gitignored).
- `Dockerfile` / `docker-compose.yml` — PHP 8.4-cli image (pdo_sqlite, pdo_mysql,
  pdo_pgsql, zip, composer); `docker/Dockerfile.swoole` and `docker/Dockerfile.swow`
  add the coroutine runtimes (opt-in `coroutines` compose profile), and the
  `mysql` / `mariadb` / `postgres` services (opt-in `dbs` profile) back the
  local server-database test targets. All tooling runs in containers, nothing
  is installed on the host.
- `phpstan.neon.dist` — PHPStan config: level 8, paths `src` + `tests`,
  `treatPhpDocTypesAsCertain: false`. A local `phpstan.neon` overrides it.

## Technology stack

- PHP >= 8.4 (uses readonly classes, typed constants, enums of modern syntax).
- Runtime deps: `cycle/orm ^2.19`, `cycle/database ^2.24`, `cycle/annotated ^4.7`,
  `cycle/migrations ^4.4`, `cycle/entity-behavior ^1.8`, `cycle/schema-builder`,
  `cycle/schema-migrations-generator`, `cycle/schema-renderer ^1.5`
  (used by `cycle:render`), `workerman/webman-framework ^2.2`, PSR-11/PSR-3.
- Dev deps: PHPUnit 13.4, PHPStan 2.3, symfony/console 8.
- Suggested (not required): `webman/console` to run the bundled `cycle:*` commands;
  PDO extensions per database driver.

## Build / test / static analysis

```bash
make install   # composer install inside the container (vendor/ is gitignored)
make test      # all suites: Unit + Functional + Integration
make stan      # phpstan level 8
```

Docker is required (no PHP on the host): the `php` service is built from
`Dockerfile` (`php:8.4-cli` + pdo_sqlite + composer). The raw equivalents are
`docker compose run --rm --no-deps php composer install` and
`vendor/bin/phpunit` / `vendor/bin/phpstan analyse` inside the container.
Composer dependencies are not committed (no composer.lock, per `.gitignore`).

## Code organization (src/)

- `Kernel.php` — immutable readonly handle to all assembled services; registered as a
  singleton in the webman container.
- `KernelBuilder.php` — the **only** place that wires everything together
  (config → connection source → DatabaseManager → schema factory → OrmFactory →
  MigrationManager). Everything else depends on contracts (dependency inversion).
- `Bootstrap.php` — webman worker-start hook; builds the kernel with `WebmanContextStore`,
  the webman container and logger.
- `Cycle.php` — static convenience locator over the container-held kernel. Also exposes
  `Cycle::destroyContext()` — the deterministic context end for non-HTTP code (timers,
  custom Workerman processes), where webman never ends the context itself; it delegates
  to `Kernel::contextStore()->destroy()` (part of the `ContextStoreInterface` contract).
- `Install.php` — webman plugin installer (copies `config/plugin/...` into the host app).
- `Contract/` — public `@api` interfaces: `ConnectionSourceInterface`, `ConnectionLease`,
  `ContextStoreInterface`, `SettingsInterface`, `SchemaFactoryInterface`,
  `RegistryProviderInterface`, `OrmFactoryInterface`, `MigrationFactoryInterface`,
  `PoolOptionsInterface`. Consumer code should depend on these.
- `Database/` — `DatabaseManager` (context-scoped leases, auto-release on context
  destroy) and the three connection source strategies (`PerContextConnectionSource`,
  `PooledConnectionSource`, `ProcessSharedConnectionSource`) sharing
  `AbstractConnectionSource` (builds Cycle `Database` objects, wires PSR-3 loggers,
  ensures SQLite directories exist).
- `Orm/OrmFactory.php` — lazily builds schema + ORM graph; each request/coroutine gets
  an ORM clone with a fresh `Heap` (no identity-map leaks between requests);
  `cycle/entity-behavior` listeners run through an `EventDrivenCommandGenerator` when
  a container is available and `orm.behaviors` is enabled. The Cycle `Factory`
  receives a `FiberSafeContainerFactory`: Cycle resolves mappers/sources through
  a Spiral container whose `Container::make()` would otherwise wrap every call
  into a temporary nested fiber, binding the connection lease acquired during
  mapper resolution to a dying fiber's context (its release then rolls back
  the running transaction mid-`EntityManager::run()`). The adapter pins the
  `ContainerScope` so resolutions stay in the caller's fiber.
- `Schema/` — `AnnotatedSchemaFactory` (Tokenizer-based attribute scanning; the
  compiler generator order follows the official Cycle ORM docs — annotated
  prerequisites: `Embeddings` → `Entities` → `TableInheritance` → `MergeColumns`
  → `ResetTables` → `GenerateRelations` → [`GenerateModifiers`] →
  `ValidateEntities` → `RenderTables` → `RenderRelations` → [`RenderModifiers`]
  → `ForeignKeys` → `MergeIndexes` → `GenerateTypecast`. Two ordering invariants
  to preserve: `ResetTables` MUST run after entity registration (earlier it is a
  no-op and the table diff becomes "additive only" — dropped columns are never
  detected) and `TableInheritance` MUST run before `RenderTables` (later the
  STI/JTI children columns never reach the tables; spiral/cycle-bridge gets this
  wrong)),
  `ArraySchemaFactory`, `CachedSchemaFactory` (decorator, plain-PHP-array cache file
  read from `orm.schema_cache`), `RegistryResolver` (unwraps cached
  decorators to reach the raw `Registry` for commands; schema-diffing commands must
  use `fresh()`, not `resolve()`, so repeated runs never see a stale registry).
- `Migrations/MigrationManager.php` — assembles native `cycle/migrations` stack;
  manages the migrations tracking table itself (the native `Migrator::configure()`
  only supports Spiral's DatabaseManager, not this package's provider).
- `Config/` — `DatabaseConfig` (plain immutable value object, 100% compatible with the
  native Cycle config format) and driver configs for MySQL/Postgres/SQLite/SQLServer
  that add `poolOptions` via `PoolOptionsInterface`.
- `Command/` — console commands, all extending `CycleCommand` (abstract base:
  lazy kernel resolution through `support\Container` — the only service-locator
  point of the package — plus an optional `setKernel()` test seam):
  `SyncCommand` (`cycle:sync [--force] [--dry-run]`), `SchemaDumpCommand`
  (`cycle:schema:dump`), `RenderCommand` (`cycle:render`), `Database\ListCommand`
  (`cycle:db:list`), `Database\TableCommand` (`cycle:db:table`) and the
  `Migrate\` family (`cycle:migrate:init`, `cycle:migrate [--one]`,
  `cycle:migrate:status`, `cycle:migrate:rollback [--all]`,
  `cycle:migrate:replay [--all]`, `cycle:migrate:generate [--split] [--run]`)
  sharing the abstract `MigrationCommand` (verifyConfigured/verifyEnvironment).
  All are ports of spiral/cycle-bridge 2.x commands; the migrate family creates
  the tracking table through `MigrationManager::configure()` because the native
  `Migrator::configure()` only supports the stock Cycle DatabaseManager.
- `Support/` — framework adapters: `WebmanContextStore` (backed by `support\Context`,
  per-fiber isolation + `onDestroy` callbacks), `WebmanSettings` (dot-notation reads
  from webman's `config()` under the plugin namespace), plus framework-free
  `ArrayContextStore`/`ArraySettings` for tests/standalone use, and `LevelFilterLogger`.

## Architecture conventions

The codebase deliberately follows SOLID and is heavily documented as such:

- **DIP**: all cross-module dependencies go through the `Contract/` interfaces;
  `KernelBuilder` is the single composition root. Do not add `new` of concrete
  services outside the builder.
- **Strategy pattern**: connection policy (`ConnectionSourceInterface`) and schema
  source (`SchemaFactoryInterface`) are chosen by config (`match` in `KernelBuilder`),
  never by code changes.
- **Lazy initialization**: schema, ORM graph and migration objects are built on first
  use, so worker boot and CLI commands never touch the database unnecessarily.
- **Coroutine safety is the prime directive**: user code must acquire database handles
  at call time (via `DatabaseManager`/`OrmFactory`), never cache them in long-lived
  properties. Every request must get isolated ORM heaps and connections; leases are
  released exactly once when the context ends.
- The `Cycle` static facade and `CycleCommand`'s container lookups are explicitly
  tolerated exceptions to injection, documented in their docblocks.

## Code style

- Every PHP file starts with `<?php` and `declare(strict_types=1);`.
- Docblocks are extensive and explanatory — when changing behavior, update the
  docblock (they document invariants, e.g. lease release rules and coroutine-safety
  constraints).
- `final` classes and constructor property promotion are the default; readonly value
  objects where mutation is not needed.
- Typed class constants (`public const string ...`) are used.
- Custom exceptions: `InvalidArgumentException` for bad config values (thrown from
  `KernelBuilder` match arms with a message listing the expected values).
- No comments that restate the code; comments explain *why* (design decisions,
  ports from other packages, safety constraints).

## Testing

- `make test` runs PHPUnit with three suites (bootstrap: `tests/bootstrap.php`):
  - `tests/Unit` — framework-free unit tests (`Support\ArrayContextStore`,
    `Support\ArraySettings`, config objects, kernel builder, schema factories).
  - `tests/Functional` — real SQLite via `ext-pdo_sqlite`: connection sources,
    DatabaseManager lifecycle, ORM heap isolation, migrations, and every console
    command driven by `Symfony\Component\Console\Tester\CommandTester`
    (kernel injected via `CycleCommand::setKernel()`).
    `tests/Functional/Feature/` (shared base `FeatureTestCase`) is the Cycle ORM
    feature matrix from the official docs: embeddables, `#[OptimisticLock]`,
    `#[CreatedAt]`/`#[UpdatedAt]` behaviors (through a minimal PSR-11
    `Fixture/BehaviorContainer`), custom repositories, typecast round-trips
    (scalars, `DateTimeImmutable`, backed enum), the ORM select
    (filter/order/pagination, `load()`, delete via EntityManager) and lazy vs
    eager relation loading (`LazyEagerLoadingTest`, observed through the
    `Fixture/QueryCounterLogger` driver query log) and the `load:` strategy
    option of the relation attributes (`EagerLoadStrategyTest`: `load: 'eager'`
    auto-loads hasMany/manyToMany on every select, default `lazy` stays
    promise-based).
    `tests/Functional/Mapper/` is the mapper matrix from the official docs:
    `StdMapper` and `ClasslessMapper` over the plain-array schema mode
    (`ArraySchemaTestCase`, incl. runtime schema override via `$orm->with()`),
    a custom `DatabaseMapper` (`#[Entity(mapper: …)]`), references
    (`Reference` + custom `ReferenceInterface`) and promise-based lazy
    relations of the default proxy mapper (`User|ReferenceInterface` union).
  - `tests/Integration` — the real webman stack: fixture app in
    `tests/Fixture/webman-app` (config + container + plugin app.php) loaded through
    `Webman\Config`, `Bootstrap::start()`, `support\Container`, `support\Context`
    and the `Cycle` facade. `tests/Integration/WebmanApp.php` boots/resets it.
    `OrmFiberLeaseTest` covers the fiber-safety regression (cascade persists in
    fibers with the pooled source);
    `SwooleCoroutineTest` / `SwowCoroutineTest`
    run the stack under the Swoole/Swow context drivers and are skipped unless
    the extension is loaded (see `make test-swoole` / `make test-swow`).
    `tests/Integration/CoroutineOrmTestCase.php` is the shared base for the
    runtime-matrix tests: it builds the kernel (`WebmanContextStore` + pooled
    source) over a fresh SQLite file or the env-configured server database,
    syncs tables, and runs the write phase inside a fiber / Swoole / Swow
    coroutine (`runtimes()` data provider; missing extensions skip). Built on
    it: `tests/Integration/Relation/` (HasOne, HasMany, BelongsTo, RefersTo,
    ManyToMany with a pivot entity, morphed HasOne/HasMany/BelongsToMorphed),
    `tests/Integration/Inheritance/` (STI and JTI polymorphic
    persist/select) and `tests/Integration/NonHttpContextTest.php` (the
    timer/custom-process pattern: every iteration ends its own context via
    `ContextStoreInterface::destroy()` — `per-context` source so the release is
    observable as a disconnected driver). Writes run inside the runtime,
    assertions run in a fresh
    context (fresh connection + fresh ORM heap) after `Context::destroy()`.
- Shared fixtures live in `tests/Fixture`: annotated entities (`Entity/User.php`,
  `Entity/Post.php`, the cascade-persisted has-many pair in `EntityRelation/`,
  plus the relation/inheritance sets `EntityRelationOneToOne/`,
  `EntityRelationManyToMany/` (with the `ArticleTag` pivot),
  `EntityRelationRefersTo/`, `EntityRelationMorphed/`, `EntitySti/`, `EntityJti/`,
  and the feature-matrix sets `EntityEmbeddable/`, `EntityOptimisticLock/`,
  `EntityBehavior/`, `EntityRepository/`, `EntityTypecast/` with the
  `BehaviorContainer` PSR-11 stub), the mapper sets `EntityMapper/`
  (array-backed entity + custom `DatabaseMapper`), `EntityPromise/`
  (promise/reference union-typed belongs-to), `EntityEagerLoad/` (relations
  with the `load: 'eager'` attribute option, incl. a many-to-many pivot) and
  `Reference/`
  (`UserIdReference` custom `ReferenceInterface`),
  `Sqlite.php` (driver/settings/dir helpers), `ServerDatabase.php` (env-driven
  `CYCLE_TEST_*` access to MySQL/MariaDB/PostgreSQL, shared by
  `DsnConnectionTest` and `CoroutineOrmTestCase`; `CYCLE_TEST_CONNECTION_SOURCE`
  reruns the runtime matrices with another connection strategy — exposed as
  `make test-{mysql,mariadb,postgres}[-swoole|-swow] CONNECTION_SOURCE=…`),
  `MigrationFile.php` (writes
  `cycle/migrations`-style fixture migrations), `coroutine-stubs.php` (PHPStan
  stubs for the optional Swoole/Swow symbols).
- phpunit runs with `failOnRisky` and `failOnWarning` — tests must not emit
  warnings or be risky. PHPUnit 13 additionally notices mocks configured without
  expectations; use `#[AllowMockObjectsWithoutExpectations]` where a mock is
  intentionally passive.

## Deployment / installation model

The package is installed into a host webman application via composer. `Install.php`
(webman plugin convention: `WEBMAN_PLUGIN = true`) copies
`config/plugin/klobanov/cycle-orm/` into the host's `base_path()`. At runtime the
host webman app loads `Bootstrap`, which builds the kernel per worker. Schema caching
(`orm.schema_cache`) is the production path: run `cycle:schema:dump` once at deploy
time to compile the cache so workers boot without re-scanning entities.

## CI

GitHub Actions workflow: `.github/workflows/main.yml` (triggers: pushes to
`main`/`1.0.x`, PRs). Jobs:

- `lint` — phplint + `php-cs-fixer fix --dry-run --diff` (PHP 8.4; the fixer
  config is `.php-cs-fixer.php`, phplint config is `.phplint.yml`; caches live
  in `var/`, which is gitignored). `overtrue/phplint` is pinned to exactly
  `9.8.3` in composer.json: 9.8.4 has a cache-manager regression (crashes with
  "At least one adapter must be specified" under `--no-cache` and picks APCu
  regardless of the configured adapter) — unpin only after verifying a fixed
  upstream release.
- `phpstan` — level 8 (`phpstan.neon.dist`).
- `sqlite` — the full test suite (Unit + Functional + Integration) on
  PHP 8.4 / 8.5 / 8.6 with SQLite.
- `mysql`, `mariadb`, `postgres` — matrix of PHP 8.4 / 8.5 / 8.6 against a
  service container each, running `--filter 'DsnConnectionTest|Relation|Inheritance|NonHttp'`
  (the DSN smoke test plus the relation/inheritance matrices and the non-HTTP
  context test on the fiber
  runtime; env-driven: `CYCLE_TEST_DRIVER/HOST/PORT/DATABASE/USER/PASSWORD` via
  `tests/Fixture/ServerDatabase.php`, skipped locally when the env is absent).
  The Swoole/Swow variants of the server-database runs are local-only
  (`make test-{mysql,mariadb,postgres}-{swoole,swow}`) — the CI images carry no
  coroutine extensions.

There is no release automation in this repository. The local docker-compose
toolchain (`Dockerfile`, `docker-compose.yml`, `Makefile` targets) is for
development only — it is not part of the shipped plugin.
